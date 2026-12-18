<?php
declare(strict_types=1);
// Encaixa — entrega de arquivos do /storage (imagens, currículos em PDF, vídeos) com link assinado,
// gerado por encUrl na API. Não abre o banco: só confere a assinatura e a validade, e envia o arquivo.
// Vídeos aceitam pedidos parciais (Range), necessários para avançar o vídeo e para o Safari/iPhone.
define('ENCAIXA', true);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/enc_storage.php';

function imgFail(int $code): void { http_response_code($code); header('Cache-Control: no-store'); header('Content-Type: text/plain; charset=utf-8'); echo $code === 410 ? 'Link expirado. Recarregue a página.' : 'Arquivo indisponível.'; exit; }

$k = (string)($_GET['k'] ?? ''); $e = (int)($_GET['e'] ?? 0); $s = (string)($_GET['s'] ?? '');
if (!preg_match(ENC_KEY_RE, $k) || !preg_match('/^[a-f0-9]{32}$/', $s)) imgFail(404);
try { $ok = hash_equals(encSig($k, $e), $s); } catch (Throwable $x) { imgFail(500); }
if (!$ok) imgFail(403);
if ($e < time()) imgFail(410);

if (encStorageDriver() === 's3') {   // migrou para o S3 depois que o link foi gerado
    try { header('Location: ' . s3Presign($k, intdiv(time(), 86400) * 86400, 172800), true, 302); } catch (Throwable $x) { imgFail(500); }
    exit;
}
$f = encLocalFile($k);
if (!is_file($f)) imgFail(404);
$size = (int)filesize($f); $mime = encMime($k); $ext = strtolower(pathinfo($k, PATHINFO_EXTENSION));
$etag = '"' . substr(sha1($k . $size . filemtime($f)), 0, 20) . '"';
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=' . max(60, $e - time()));
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header('Accept-Ranges: bytes');
if ($ext === 'pdf') header('Content-Disposition: inline; filename="curriculo.pdf"');
elseif (in_array($ext, ['jpg', 'png'], true)) header("Content-Security-Policy: default-src 'none'; sandbox");
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }

$ini = 0; $fim = $size - 1;
if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && $size > 0) {
    if ($m[1] === '' && $m[2] !== '') { $ini = max(0, $size - (int)$m[2]); }
    else { $ini = (int)$m[1]; if ($m[2] !== '') $fim = min($fim, (int)$m[2]); }
    if ($ini > $fim || $ini >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
    http_response_code(206); header('Content-Range: bytes ' . $ini . '-' . $fim . '/' . $size);
}
$len = $fim - $ini + 1;
header('Content-Length: ' . $len);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
$fh = fopen($f, 'rb'); fseek($fh, $ini);
while ($len > 0 && !feof($fh)) { $b = fread($fh, (int)min(65536, $len)); if ($b === false) break; echo $b; $len -= strlen($b); flush(); }
fclose($fh);
