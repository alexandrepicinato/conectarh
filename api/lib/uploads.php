<?php
declare(strict_types=1);
// Encaixa — imagens: foto de perfil, logo, fotos do trabalho e projetos em destaque.
// Os arquivos vão para o armazenamento configurado (pasta /storage ou S3 — lib/enc_storage.php)
// e cada um é registrado em enc_uploads (dono, tipo, tamanho, se está em uso).
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

const UPLOAD_KINDS = ['perfil' => 640, 'logo' => 640, 'trabalho' => 1600, 'projeto' => 1600];   // lado maior, em px
const UPLOAD_MAX_BYTES = 8 * 1024 * 1024;
const UPLOAD_MAX_PIXELS = 40000000;
const UPLOAD_PER_DAY = 200;

function uploadErrorText(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Imagem grande demais para o servidor. Tente uma foto menor.',
        UPLOAD_ERR_PARTIAL => 'O envio foi interrompido. Tente de novo.',
        UPLOAD_ERR_NO_FILE => 'Escolha uma imagem.',
        default => 'Não foi possível receber a imagem (código ' . $code . ').',
    };
}

/** abre a imagem com GD, corrige a orientação e reduz; devolve [bytes, ext, w, h] */
function encodeImage(string $raw, string $mime, string $kind, int $girar = 0): array {
    $max = UPLOAD_KINDS[$kind];
    if (!function_exists('imagecreatefromstring')) {
        if ($girar) throw new ApiError('Este servidor não tem a extensão GD do PHP, necessária para girar imagens.', 500);
        if ($mime === 'image/webp') throw new ApiError('Envie a imagem em JPG ou PNG.');
        $i = @getimagesizefromstring($raw);
        return [$raw, $mime === 'image/png' ? 'png' : 'jpg', (int)($i[0] ?? 0), (int)($i[1] ?? 0)];
    }
    // Recodifica: remove metadados (GPS, EXIF) e qualquer conteúdo que não seja imagem.
    $src = @imagecreatefromstring($raw);
    if (!$src) throw new ApiError('Não foi possível ler a imagem. Tente outra foto.');
    $rot = 0;
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $ex = @exif_read_data('data://image/jpeg;base64,' . base64_encode($raw));
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
    }
    $rot += $girar;   // imagerotate gira no sentido anti-horário
    if ($rot % 360) { $r = imagerotate($src, (float)($rot % 360), 0); if ($r) { imagedestroy($src); $src = $r; } }
    $sw = imagesx($src); $sh = imagesy($src);
    $k = min(1, $max / max($sw, $sh)); $dw = max(1, (int)round($sw * $k)); $dh = max(1, (int)round($sh * $k));
    $alpha = $kind === 'logo' && $mime === 'image/png' || $kind === 'logo' && $mime === 'image/webp';
    $dst = imagecreatetruecolor($dw, $dh);
    if ($alpha) { imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); }
    else imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
    ob_start(); $alpha ? imagepng($dst, null, 7) : imagejpeg($dst, null, 82); $bytes = (string)ob_get_clean();
    imagedestroy($src); imagedestroy($dst);
    return [$bytes, $alpha ? 'png' : 'jpg', $dw, $dh];
}

/** grava no armazenamento e registra; devolve ['key','url','w','h'] */
function storeImage(array $u, string $kind, string $bytes, string $ext, int $w, int $h): array {
    $key = 'encaixa/' . $kind . '/' . gmdate('Y') . '/' . gmdate('m') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    encPut($key, $bytes, $ext === 'png' ? 'image/png' : 'image/jpeg');
    q('INSERT INTO enc_uploads(id,user_id,path,kind,bytes,driver,w,h,attached,created_at) VALUES(?,?,?,?,?,?,?,?,0,?)',
      [uuid(), $u['id'], $key, $kind, strlen($bytes), encStorageDriver(), $w, $h, now()]);
    if (random_int(1, 10) === 1) cleanupOrphanUploads();
    return ['key' => $key, 'url' => encUrl($key), 'w' => $w, 'h' => $h];
}

function checkDailyLimit(array $u): void {
    $hoje = one('SELECT COUNT(*) n FROM enc_uploads WHERE user_id=? AND created_at>?', [$u['id'], gmdate('Y-m-d H:i:s', time() - 86400)]);
    if ((int)($hoje['n'] ?? 0) >= UPLOAD_PER_DAY) throw new ApiError('Limite diário de imagens atingido. Tente amanhã.', 429);
}

/** POST multipart (file, kind) */
function saveImageUpload(array $u, string $kind): array {
    if (!isset(UPLOAD_KINDS[$kind])) throw new ApiError('Tipo de imagem inválido.');
    $f = $_FILES['file'] ?? null;
    if (!is_array($f) || is_array($f['error'] ?? null)) throw new ApiError('Escolha uma imagem.');
    if ((int)$f['error'] !== UPLOAD_ERR_OK) throw new ApiError(uploadErrorText((int)$f['error']));
    if (!is_uploaded_file((string)$f['tmp_name']) && getenv('ENCAIXA_TEST') !== '1') throw new ApiError('Envio inválido.');
    $size = (int)$f['size'];
    if ($size <= 0 || $size > UPLOAD_MAX_BYTES) throw new ApiError('A imagem deve ter até 8 MB.');
    $raw = (string)file_get_contents((string)$f['tmp_name']);
    $info = @getimagesizefromstring($raw);
    $mime = $info['mime'] ?? '';
    if (!$info || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) throw new ApiError('Envie uma imagem JPG, PNG ou WEBP.');
    if ((int)$info[0] < 16 || (int)$info[1] < 16 || (int)$info[0] * (int)$info[1] > UPLOAD_MAX_PIXELS) throw new ApiError('Dimensões da imagem fora do permitido.');
    checkDailyLimit($u);
    [$bytes, $ext, $w, $h] = encodeImage($raw, $mime, $kind);
    return storeImage($u, $kind, $bytes, $ext, $w, $h);
}

/** gira uma imagem já enviada (gera um arquivo novo; o antigo sai quando o cadastro for salvo) */
function rotateUpload(array $u, string $key, int $graus): array {
    if (!in_array($graus, [90, -90, 180], true)) throw new ApiError('Giro inválido.');
    if (!preg_match(ENC_KEY_RE, $key) && !preg_match(ENC_LEGACY_RE, $key)) throw new ApiError('Imagem inválida.');
    $r = one('SELECT user_id, kind FROM enc_uploads WHERE path=?', [$key]);
    if (!$r || ($r['user_id'] !== $u['id'] && empty($u['is_admin']))) throw new ApiError('Imagem inválida.');
    checkDailyLimit($u);
    $kind = isset(UPLOAD_KINDS[$r['kind']]) ? $r['kind'] : 'trabalho';
    $raw = encGet($key);
    $mime = str_ends_with($key, '.png') ? 'image/png' : 'image/jpeg';
    [$bytes, $ext, $w, $h] = encodeImage($raw, $mime, $kind, -$graus);   // +90 = horário
    return storeImage($u, $kind, $bytes, $ext, $w, $h);
}

/** aceita '' (remover) ou uma chave enviada por este usuário (ou já presente no registro); marca como em uso */
function validUploadKey(array $u, string $p, array $jaUsados = [], array $tipos = []): string {
    $p = trim($p);
    if ($p === '') return '';
    if (!encIsKey($p)) throw new ApiError('Arquivo inválido.');
    if ($tipos && preg_match('#^encaixa/([a-z]+)/#', $p, $m) && !in_array($m[1], $tipos, true)) throw new ApiError('Arquivo inválido para este campo.');
    if (!in_array($p, $jaUsados, true)) {
        $r = one('SELECT user_id FROM enc_uploads WHERE path=?', [$p]);
        if (!$r || ($r['user_id'] !== $u['id'] && empty($u['is_admin']))) throw new ApiError('Imagem inválida.');
    }
    q('UPDATE enc_uploads SET attached=1 WHERE path=?', [$p]);
    return $p;
}
function validUploadPath(array $u, string $p, array $jaUsados = []): string { return validUploadKey($u, $p, $jaUsados); }

/** apaga imagens que deixaram de ser usadas */
function discardUploads(array $paths): void {
    foreach (array_unique($paths) as $p) {
        if (!is_string($p) || !encIsKey($p)) continue;
        encDelete($p);
        try { q('DELETE FROM enc_uploads WHERE path=?', [$p]); } catch (Throwable $e) {}
    }
}

/** imagens enviadas e nunca salvas no cadastro (mais de 2 dias) */
function cleanupOrphanUploads(int $lim = 30): int {
    $n = 0;
    try {
        foreach (all('SELECT path FROM enc_uploads WHERE attached=0 AND path LIKE ? AND created_at<? LIMIT ' . max(1, min(500, $lim)), ['encaixa/%', gmdate('Y-m-d H:i:s', time() - 172800)]) as $r) { discardUploads([$r['path']]); $n++; }
    } catch (Throwable $e) {}
    return $n;
}

/** fotos do trabalho e projetos em destaque: [{t, k, l, d}] (+ c1/c2 dos registros antigos, sem imagem) */
function sanitizeFotos(array $u, $lista, array $antigos): array {
    if (!is_array($lista)) return [];
    $usados = fotoPaths($antigos);
    $out = [];
    foreach (array_slice($lista, 0, 30) as $f) {
        if (!is_array($f)) continue;
        $x = ['t' => in_array($f['t'] ?? '', ['trabalho', 'projeto'], true) ? $f['t'] : 'trabalho', 'l' => str($f, 'l', 80)];
        $cand = (string)($f['k'] ?? '');
        if ($cand === '' && encIsKey((string)($f['u'] ?? ''))) $cand = (string)$f['u'];   // 4.4.2 guardava o caminho em "u"
        $key = validUploadKey($u, $cand, $usados, ['trabalho', 'projeto']);
        if ($key !== '') $x['k'] = $key;
        foreach (['c1', 'c2'] as $c) if (isset($f[$c]) && preg_match('/^#[0-9a-f]{6}$/i', (string)$f[$c])) $x[$c] = $f[$c];
        if ($x['t'] === 'projeto') $x['d'] = str($f, 'd', 400);
        if (!isset($x['k']) && !isset($x['c1'])) continue;
        $out[] = $x;
    }
    return $out;
}
function fotoPaths(array $lista): array {
    return array_values(array_filter(array_map(fn($f) => is_array($f) ? (string)($f['k'] ?? (encIsKey((string)($f['u'] ?? '')) ? $f['u'] : '')) : '', $lista)));
}
/** como as fotos saem para a tela: com link assinado em "u" */
function fotosOut(array $lista): array {
    return array_map(function ($f) {
        if (!is_array($f)) return $f;
        $k = (string)($f['k'] ?? (encIsKey((string)($f['u'] ?? '')) ? $f['u'] : ''));
        unset($f['u']);
        if ($k !== '') { $f['k'] = $k; $f['u'] = encUrl($k); }
        return $f;
    }, $lista);
}
