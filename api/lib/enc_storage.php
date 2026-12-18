<?php
declare(strict_types=1);
// Encaixa — armazenamento de arquivos (imagens).
//   driver "local" (padrão): pasta /storage da hospedagem, fechada para acesso direto; as imagens saem por
//                            api/img.php com link assinado (validade de 1 a 2 dias).
//   driver "s3":             qualquer serviço compatível com S3 (AWS S3, Cloudflare R2, Wasabi, MinIO).
//                            Bucket privado; links pré-assinados (SigV4) ou CDN pública.
// Configuração em api/config.php → chave 'storage' (veja config.storage.exemplo.php).
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

const ENC_KEY_RE    = '#^encaixa/(perfil|logo|trabalho|projeto|cv|video|doc)/\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|pdf|mp4|webm|mov)$#';
const ENC_LEGACY_RE = '#^uploads/encaixa/\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png)$#';   // versão 4.4.2

function encStorageCfg(): array { $c = cfg('storage', []); return is_array($c) ? $c : []; }
function encStorageDriver(): string { return strtolower((string)(encStorageCfg()['driver'] ?? 'local')) === 's3' ? 's3' : 'local'; }
function encIsKey(string $k): bool { return (bool)preg_match(ENC_KEY_RE, $k) || (bool)preg_match(ENC_LEGACY_RE, $k); }
const ENC_MIMES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime'];
function encMime(string $k): string { return ENC_MIMES[strtolower(pathinfo($k, PATHINFO_EXTENSION))] ?? 'application/octet-stream'; }

/* ---------------- pasta local ---------------- */
function encStoragePath(): string {
    $p = trim((string)(encStorageCfg()['path'] ?? ''));
    if ($p === '') $p = dirname(__DIR__, 2) . '/storage';
    return rtrim($p, '/\\');
}
function encStorageProtect(): void {
    $p = encStoragePath();
    if (!is_dir($p) && !@mkdir($p, 0755, true) && !is_dir($p)) throw new ApiError('Não foi possível criar a pasta storage no servidor. Crie a pasta "storage" ao lado do index.html (permissão 755).', 500);
    if (!is_file($p . '/.htaccess')) @file_put_contents($p . '/.htaccess', "# Encaixa: sem acesso direto. As imagens saem por api/img.php com link assinado.\nRequire all denied\nOptions -Indexes\n<IfModule mod_php.c>\n  php_flag engine off\n</IfModule>\n");
    if (!is_file($p . '/index.html')) @file_put_contents($p . '/index.html', '');
}
function encLocalFile(string $k): string {
    if (preg_match(ENC_LEGACY_RE, $k)) return dirname(__DIR__, 2) . '/' . $k;
    return encStoragePath() . '/' . $k;
}

/** chave secreta dos links assinados: config 'storage.secret' ou arquivo storage/.chave criado sozinho */
function encStorageSecret(): string {
    $s = (string)(encStorageCfg()['secret'] ?? '');
    if (strlen($s) >= 16) return $s;
    $f = encStoragePath() . '/.chave';
    if (is_file($f)) { $v = trim((string)@file_get_contents($f)); if (strlen($v) >= 32) return $v; }
    encStorageProtect();
    $h = @fopen($f, 'x');
    if ($h) { $v = bin2hex(random_bytes(32)); fwrite($h, $v); fclose($h); @chmod($f, 0600); return $v; }
    usleep(50000); $v = trim((string)@file_get_contents($f));
    if (strlen($v) < 32) throw new ApiError('Não foi possível criar a chave do armazenamento.', 500);
    return $v;
}

/* ---------------- operações ---------------- */
function encPut(string $k, string $bytes, string $mime): void {
    if (!preg_match(ENC_KEY_RE, $k)) throw new ApiError('Chave de arquivo inválida.', 500);
    if (encStorageDriver() === 's3') { s3Request('PUT', $k, $bytes, $mime); return; }
    encStorageProtect();
    $f = encLocalFile($k); $d = dirname($f);
    if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) throw new ApiError('Não foi possível gravar a imagem no servidor.', 500);
    if (@file_put_contents($f, $bytes, LOCK_EX) === false) throw new ApiError('Não foi possível gravar a imagem no servidor.', 500);
    @chmod($f, 0644);
}
/** grava a partir de um arquivo (vídeos e PDFs grandes: sem carregar tudo na memória) */
function encPutFile(string $k, string $file, string $mime): void {
    if (!preg_match(ENC_KEY_RE, $k)) throw new ApiError('Chave de arquivo inválida.', 500);
    if (encStorageDriver() === 's3') { s3PutFile($k, $file, $mime); @unlink($file); return; }
    encStorageProtect();
    $f = encLocalFile($k); $d = dirname($f);
    if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) throw new ApiError('Não foi possível gravar o arquivo no servidor.', 500);
    if (!@rename($file, $f)) { if (!@copy($file, $f)) throw new ApiError('Não foi possível gravar o arquivo no servidor.', 500); @unlink($file); }
    @chmod($f, 0644);
}
/** pasta temporária para envios em partes */
function encTmpDir(): string {
    encStorageProtect(); $d = encStoragePath() . '/tmp';
    if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) throw new ApiError('Não foi possível criar a pasta temporária.', 500);
    return $d;
}
function encGet(string $k): string {
    if (!encIsKey($k)) throw new ApiError('Imagem inválida.');
    if (encStorageDriver() === 's3' && !preg_match(ENC_LEGACY_RE, $k)) return s3Request('GET', $k);
    $f = encLocalFile($k); $b = is_file($f) ? @file_get_contents($f) : false;
    if ($b === false) throw new ApiError('Imagem não encontrada.', 404);
    return $b;
}
function encDelete(string $k): void {
    if (!encIsKey($k)) return;
    if (encStorageDriver() === 's3' && !preg_match(ENC_LEGACY_RE, $k)) { try { s3Request('DELETE', $k); } catch (Throwable $e) {} return; }
    @unlink(encLocalFile($k));
}

/** link para exibir a imagem. Validade até o fim do dia seguinte: o link não muda durante o dia (o navegador guarda em cache). */
function encUrl(?string $k): ?string {
    $k = (string)$k;
    if ($k === '' || !encIsKey($k)) return null;
    if (preg_match(ENC_LEGACY_RE, $k)) return $k;   // 4.4.2: pasta pública antiga
    $dia = intdiv(time(), 86400) * 86400;
    if (encStorageDriver() === 's3') {
        $c = s3Cfg();
        if (!empty($c['cdn']) && !empty($c['publico'])) return rtrim((string)$c['cdn'], '/') . '/' . $k;
        return s3Presign($k, $dia, 172800);
    }
    $e = $dia + 172800;
    return 'api/img.php?k=' . rawurlencode($k) . '&e=' . $e . '&s=' . encSig($k, $e);
}
function encSig(string $k, int $e): string { return substr(hash_hmac('sha256', $k . '|' . $e, encStorageSecret()), 0, 32); }

/* ---------------- S3 (SigV4, sem SDK) ---------------- */
function s3Cfg(): array {
    $c = encStorageCfg()['s3'] ?? [];
    $c = is_array($c) ? $c : [];
    foreach (['bucket', 'region', 'key', 'secret'] as $x) if (empty($c[$x])) throw new ApiError('Armazenamento S3 sem "' . $x . '" na configuração.', 500);
    return $c;
}
/** [esquema, host, prefixo do caminho] */
function s3Endpoint(array $c): array {
    $ep = trim((string)($c['endpoint'] ?? ''));
    $path = !empty($c['path_style']);
    if ($ep === '') { $host = 's3.' . $c['region'] . '.amazonaws.com'; $scheme = 'https'; }
    else { $u = parse_url($ep); $scheme = $u['scheme'] ?? 'https'; $host = ($u['host'] ?? $ep) . (isset($u['port']) ? ':' . $u['port'] : ''); }
    return $path ? [$scheme, $host, '/' . $c['bucket']] : [$scheme, $c['bucket'] . '.' . $host, ''];
}
function s3Uri(string $prefix, string $k): string { return $prefix . '/' . implode('/', array_map('rawurlencode', explode('/', $k))); }
function s3Query(array $q): string { ksort($q, SORT_STRING); $o = []; foreach ($q as $a => $b) $o[] = rawurlencode((string)$a) . '=' . rawurlencode((string)$b); return implode('&', $o); }
/** assinatura SigV4; $headers com nomes em minúsculas. Devolve [assinatura, cabeçalhos assinados]. */
function s3Signature(string $method, string $uri, array $query, array $headers, string $payloadHash, string $amzDate, string $region, string $secret): array {
    ksort($headers, SORT_STRING);
    $ch = ''; foreach ($headers as $n => $v) $ch .= $n . ':' . trim(preg_replace('/\s+/', ' ', (string)$v)) . "\n";
    $signed = implode(';', array_keys($headers));
    $creq = $method . "\n" . $uri . "\n" . s3Query($query) . "\n" . $ch . "\n" . $signed . "\n" . $payloadHash;
    $day = substr($amzDate, 0, 8); $scope = $day . '/' . $region . '/s3/aws4_request';
    $sts = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n" . hash('sha256', $creq);
    $k = hash_hmac('sha256', $day, 'AWS4' . $secret, true);
    $k = hash_hmac('sha256', $region, $k, true);
    $k = hash_hmac('sha256', 's3', $k, true);
    $k = hash_hmac('sha256', 'aws4_request', $k, true);
    return [hash_hmac('sha256', $sts, $k), $signed];
}
function s3Presign(string $k, int $inicio, int $validade, ?array $c = null): string {
    $c = $c ?? s3Cfg(); [$scheme, $host, $prefix] = s3Endpoint($c);
    $amz = gmdate('Ymd\THis\Z', $inicio); $uri = s3Uri($prefix, $k);
    $q = ['X-Amz-Algorithm' => 'AWS4-HMAC-SHA256', 'X-Amz-Credential' => $c['key'] . '/' . substr($amz, 0, 8) . '/' . $c['region'] . '/s3/aws4_request',
          'X-Amz-Date' => $amz, 'X-Amz-Expires' => (string)min(604800, $validade), 'X-Amz-SignedHeaders' => 'host'];
    [$sig] = s3Signature('GET', $uri, $q, ['host' => $host], 'UNSIGNED-PAYLOAD', $amz, (string)$c['region'], (string)$c['secret']);
    $q['X-Amz-Signature'] = $sig;
    return $scheme . '://' . $host . $uri . '?' . s3Query($q);
}
function s3Request(string $method, string $k, string $body = '', string $mime = ''): string {
    $c = s3Cfg(); [$scheme, $host, $prefix] = s3Endpoint($c);
    $amz = gmdate('Ymd\THis\Z'); $uri = s3Uri($prefix, $k); $ph = hash('sha256', $body);
    $h = ['host' => $host, 'x-amz-content-sha256' => $ph, 'x-amz-date' => $amz];
    if ($method === 'PUT') { $h['content-type'] = $mime ?: 'application/octet-stream'; $h['cache-control'] = 'private, max-age=31536000, immutable'; }
    [$sig, $signed] = s3Signature($method, $uri, [], $h, $ph, $amz, (string)$c['region'], (string)$c['secret']);
    $h['authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $c['key'] . '/' . substr($amz, 0, 8) . '/' . $c['region'] . '/s3/aws4_request, SignedHeaders=' . $signed . ', Signature=' . $sig;
    $lines = []; foreach ($h as $n => $v) if ($n !== 'host') $lines[] = $n . ': ' . $v;
    $url = $scheme . '://' . $host . $uri;
    if (!function_exists('curl_init')) throw new ApiError('O servidor precisa da extensão cURL para usar o S3.', 500);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $lines, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8]);
    if ($method === 'PUT') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($resp === false) throw new ApiError('Falha ao falar com o armazenamento S3: ' . $err, 502);
    if ($method === 'DELETE' && ($code === 204 || $code === 404)) return '';
    if ($code === 404) throw new ApiError('Imagem não encontrada.', 404);
    if ($code < 200 || $code >= 300) throw new ApiError('Armazenamento S3 recusou a operação (HTTP ' . $code . ').', 502);
    return (string)$resp;
}

function s3PutFile(string $k, string $file, string $mime): void {
    $c = s3Cfg(); [$scheme, $host, $prefix] = s3Endpoint($c);
    $amz = gmdate('Ymd\THis\Z'); $uri = s3Uri($prefix, $k); $ph = (string)hash_file('sha256', $file); $size = (int)filesize($file);
    $h = ['host' => $host, 'x-amz-content-sha256' => $ph, 'x-amz-date' => $amz, 'content-type' => $mime, 'cache-control' => 'private, max-age=31536000, immutable'];
    [$sig, $signed] = s3Signature('PUT', $uri, [], $h, $ph, $amz, (string)$c['region'], (string)$c['secret']);
    $h['authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $c['key'] . '/' . substr($amz, 0, 8) . '/' . $c['region'] . '/s3/aws4_request, SignedHeaders=' . $signed . ', Signature=' . $sig;
    $lines = ['Content-Length: ' . $size, 'Expect:']; foreach ($h as $n => $v) if ($n !== 'host') $lines[] = $n . ': ' . $v;
    if (!function_exists('curl_init')) throw new ApiError('O servidor precisa da extensão cURL para usar o S3.', 500);
    $fh = fopen($file, 'rb'); $ch = curl_init($scheme . '://' . $host . $uri);
    curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => $size, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $lines, CURLOPT_TIMEOUT => 300, CURLOPT_CONNECTTIMEOUT => 8]);
    $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch); fclose($fh);
    if ($resp === false) throw new ApiError('Falha ao falar com o armazenamento S3: ' . $err, 502);
    if ($code < 200 || $code >= 300) throw new ApiError('Armazenamento S3 recusou o arquivo (HTTP ' . $code . ').', 502);
}

/** situação do armazenamento para o health (sem segredos) */
function encStorageStatus(): array {
    $d = encStorageDriver();
    if ($d === 's3') { try { $c = s3Cfg(); return ['driver' => 's3', 'bucket' => $c['bucket'], 'ok' => true]; } catch (Throwable $e) { return ['driver' => 's3', 'ok' => false, 'erro' => $e->getMessage()]; } }
    $p = encStoragePath();
    return ['driver' => 'local', 'ok' => is_dir($p) ? is_writable($p) : is_writable(dirname($p))];
}
