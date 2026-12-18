<?php
declare(strict_types=1);
// Encaixa — anexos do profissional e verificações do perfil.
//   • Currículo em PDF, vídeo de apresentação e documento (RG/CNH) para verificar o CPF:
//     envio em partes de 1 MB (funciona mesmo com upload_max_filesize = 2M da hospedagem).
//   • Telefone confirmado por código enviado no WhatsApp.
//   • CPF verificado pela equipe (Superadmin) a partir do documento enviado; o documento é apagado depois da análise.
//   • Os itens do perfil (foto, currículo, vídeo, experiências, habilidades, apresentação) são calculados
//     a partir do que existe de fato — o profissional não marca nada à mão.
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

const ANEXO_TIPOS = [
    'cv'    => ['max' => 10 * 1024 * 1024, 'ext' => ['pdf']],
    'video' => ['max' => 80 * 1024 * 1024, 'ext' => ['mp4', 'webm', 'mov']],
    'doc'   => ['max' => 10 * 1024 * 1024, 'ext' => ['pdf', 'jpg', 'png']],
];
const ANEXO_COL = ['cv' => 'cv_key', 'video' => 'video_key', 'doc' => 'doc_key'];
const CHUNK = 1048576;

/** tipo real do arquivo pelos primeiros bytes (não confia no nome nem no navegador) */
function sniffExt(string $file): ?string {
    $h = (string)@file_get_contents($file, false, null, 0, 64);
    if (str_starts_with($h, '%PDF-')) return 'pdf';
    if (str_starts_with($h, "\xFF\xD8\xFF")) return 'jpg';
    if (str_starts_with($h, "\x89PNG\r\n\x1A\n")) return 'png';
    if (str_starts_with($h, "\x1A\x45\xDF\xA3")) return 'webm';
    if (strlen($h) >= 12 && substr($h, 4, 4) === 'ftyp') return substr($h, 8, 2) === 'qt' ? 'mov' : 'mp4';
    return null;
}
function anexoMeu(array $u): array {
    $w = one('SELECT * FROM enc_workers WHERE user_id=? ORDER BY created_at LIMIT 1', [$u['id']]);
    if (!$w) throw new ApiError('Crie seu perfil de profissional primeiro.');
    return $w;
}

/* ---------- envio em partes ---------- */
function anexoInicio(array $u, array $in): array {
    $tipo = (string)($in['tipo'] ?? ''); $size = (int)($in['size'] ?? 0);
    if (!isset(ANEXO_TIPOS[$tipo])) throw new ApiError('Tipo de anexo inválido.');
    if ($size <= 0) throw new ApiError('Arquivo vazio.');
    if ($size > ANEXO_TIPOS[$tipo]['max']) throw new ApiError('Arquivo grande demais (máximo ' . (ANEXO_TIPOS[$tipo]['max'] >> 20) . ' MB).');
    anexoMeu($u); checkDailyLimit($u);
    // limpa envios abandonados (mais de 6 horas)
    foreach (glob(encTmpDir() . '/*', GLOB_ONLYDIR) ?: [] as $d) if (@filemtime($d) < time() - 21600) { array_map('unlink', glob($d . '/*') ?: []); @rmdir($d); }
    $id = bin2hex(random_bytes(16)); $d = encTmpDir() . '/' . $id;
    if (!@mkdir($d, 0700)) throw new ApiError('Não foi possível iniciar o envio.', 500);
    file_put_contents($d . '/meta.json', jenc(['user' => $u['id'], 'tipo' => $tipo, 'size' => $size, 'ts' => time()]));
    touch($d . '/dados');
    return ['id' => $id, 'parte' => CHUNK];
}
function anexoMeta(array $u, string $id): array {
    if (!preg_match('/^[a-f0-9]{32}$/', $id)) throw new ApiError('Envio inválido.');
    $d = encTmpDir() . '/' . $id; $m = jdec((string)@file_get_contents($d . '/meta.json'));
    if (!$m || ($m['user'] ?? '') !== $u['id']) throw new ApiError('Envio não encontrado. Comece de novo.', 404);
    return [$d, $m];
}
function anexoParte(array $u): array {
    [$d, $m] = anexoMeta($u, (string)($_POST['id'] ?? ''));
    $f = $_FILES['parte'] ?? null;
    if (!is_array($f) || (int)($f['error'] ?? 1) !== UPLOAD_ERR_OK) throw new ApiError(uploadErrorText((int)($f['error'] ?? UPLOAD_ERR_NO_FILE)));
    if (!is_uploaded_file((string)$f['tmp_name']) && getenv('ENCAIXA_TEST') !== '1') throw new ApiError('Envio inválido.');
    $off = (int)($_POST['offset'] ?? -1); clearstatcache(); $atual = (int)filesize($d . '/dados');
    if ($off !== $atual) return ['recebido' => $atual];   // parte repetida ou fora de ordem: o navegador continua de onde parou
    $b = (string)file_get_contents((string)$f['tmp_name']);
    if (strlen($b) > CHUNK || $atual + strlen($b) > (int)$m['size']) throw new ApiError('Parte maior que o esperado.');
    file_put_contents($d . '/dados', $b, FILE_APPEND | LOCK_EX); touch($d);
    return ['recebido' => $atual + strlen($b)];
}
function anexoFim(array $u, array $in): array {
    [$d, $m] = anexoMeta($u, (string)($in['id'] ?? ''));
    $file = $d . '/dados'; clearstatcache();
    $limpa = function () use ($d) { @unlink($d . '/dados'); @unlink($d . '/meta.json'); @rmdir($d); };
    if ((int)filesize($file) !== (int)$m['size']) { $limpa(); throw new ApiError('O envio ficou incompleto. Tente de novo.'); }
    $tipo = $m['tipo']; $ext = sniffExt($file);
    if (!$ext || !in_array($ext, ANEXO_TIPOS[$tipo]['ext'], true)) {
        $limpa();
        throw new ApiError(['cv' => 'O currículo precisa ser um arquivo PDF.', 'video' => 'Envie o vídeo em MP4, MOV ou WEBM.', 'doc' => 'Envie o documento em PDF, JPG ou PNG.'][$tipo]);
    }
    $key = 'encaixa/' . $tipo . '/' . gmdate('Y') . '/' . gmdate('m') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    $size = (int)filesize($file);
    encPutFile($key, $file, ENC_MIMES[$ext]); $limpa();
    q('INSERT INTO enc_uploads(id,user_id,path,kind,bytes,driver,w,h,attached,created_at) VALUES(?,?,?,?,?,?,0,0,0,?)', [uuid(), $u['id'], $key, $tipo, $size, encStorageDriver(), now()]);

    // grava no perfil e apaga o anexo anterior
    $w = anexoMeu($u); $col = ANEXO_COL[$tipo]; $antigo = (string)($w[$col] ?? '');
    if ($tipo === 'doc') q("UPDATE enc_workers SET doc_key=?, doc_status='pendente', doc_motivo=NULL, doc_em=? WHERE id=?", [$key, now(), $w['id']]);
    else q("UPDATE enc_workers SET $col=?, $tipo=1 WHERE id=?", [$key, $w['id']]);
    q('UPDATE enc_uploads SET attached=1 WHERE path=?', [$key]);
    if ($antigo && $antigo !== $key) discardUploads([$antigo]);
    bump();
    return ['ok' => true, 'key' => $key, 'url' => encUrl($key)];
}
function anexoRemover(array $u, array $in): array {
    $tipo = (string)($in['tipo'] ?? '');
    if (!in_array($tipo, ['cv', 'video'], true)) throw new ApiError('Tipo de anexo inválido.');
    $w = anexoMeu($u); $col = ANEXO_COL[$tipo]; $antigo = (string)($w[$col] ?? '');
    q("UPDATE enc_workers SET $col=NULL, $tipo=0 WHERE id=?", [$w['id']]);
    if ($antigo) discardUploads([$antigo]);
    bump(); return ['ok' => true];
}

/* ---------- telefone: código no WhatsApp ---------- */
function telCodigo(array $u): array {
    $w = anexoMeu($u); $tel = preg_replace('/\D/', '', (string)$w['tel']);
    if (strlen($tel) < 10) throw new ApiError('Cadastre um telefone com DDD em "Editar meus dados" antes de confirmar.');
    if ((int)$w['tel_verif']) return ['ok' => true, 'jaConfirmado' => true];
    $wa = cfg('whatsapp', []);
    if (empty($wa['provider'])) throw new ApiError('A confirmação pelo WhatsApp ainda não foi ativada pela plataforma. Tente mais tarde.');
    $ult = one('SELECT created_at FROM enc_phone_codes WHERE worker_id=? ORDER BY created_at DESC LIMIT 1', [$w['id']]);
    if ($ult && strtotime($ult['created_at'] . ' UTC') > time() - 60) throw new ApiError('Aguarde 1 minuto para pedir outro código.', 429);
    $n = one('SELECT COUNT(*) n FROM enc_phone_codes WHERE worker_id=? AND created_at>?', [$w['id'], gmdate('Y-m-d H:i:s', time() - 86400)]);
    if ((int)($n['n'] ?? 0) >= 5) throw new ApiError('Limite de 5 códigos por dia. Tente amanhã.', 429);
    $cod = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q('INSERT INTO enc_phone_codes(id,worker_id,tel,code_hash,tentativas,expira_em,created_at) VALUES(?,?,?,?,0,?,?)',
      [uuid(), $w['id'], $tel, hash_hmac('sha256', $cod, $w['id']), gmdate('Y-m-d H:i:s', time() + 600), now()]);
    if (!sendWhatsApp($tel, ['title' => 'Código Encaixa: ' . $cod, 'body' => 'Use este código para confirmar seu telefone. Ele vale por 10 minutos. Se não foi você, ignore.'])) {
        q('DELETE FROM enc_phone_codes WHERE worker_id=? AND created_at=(SELECT m FROM (SELECT MAX(created_at) m FROM enc_phone_codes WHERE worker_id=?) t)', [$w['id'], $w['id']]);
        throw new ApiError('Não foi possível enviar o código pelo WhatsApp agora. Confira o número e tente de novo em alguns minutos.', 502);
    }
    return ['ok' => true, 'final' => substr($tel, -4)];
}
function telConfirmar(array $u, array $in): array {
    $w = anexoMeu($u); $cod = preg_replace('/\D/', '', (string)($in['codigo'] ?? ''));
    $tel = preg_replace('/\D/', '', (string)$w['tel']);
    $r = one('SELECT * FROM enc_phone_codes WHERE worker_id=? ORDER BY created_at DESC LIMIT 1', [$w['id']]);
    if (!$r || strtotime($r['expira_em'] . ' UTC') < time()) throw new ApiError('Código vencido. Peça um novo.');
    if ((int)$r['tentativas'] >= 5) throw new ApiError('Muitas tentativas. Peça um novo código.');
    if ($r['tel'] !== $tel) throw new ApiError('O telefone mudou. Peça um novo código.');
    if (strlen($cod) !== 6 || !hash_equals($r['code_hash'], hash_hmac('sha256', $cod, $w['id']))) {
        q('UPDATE enc_phone_codes SET tentativas=tentativas+1 WHERE id=?', [$r['id']]);
        throw new ApiError('Código incorreto.');
    }
    q('UPDATE enc_workers SET tel_verif=1 WHERE id=?', [$w['id']]);
    q('DELETE FROM enc_phone_codes WHERE worker_id=?', [$w['id']]);
    bump(); return ['ok' => true];
}

/* ---------- CPF: análise do documento pela equipe ---------- */
function verifLista(): array {
    return array_map(fn($w) => ['workerId' => $w['id'], 'nome' => $w['nome'], 'documento' => $w['documento'], 'nascimento' => $w['nascimento'], 'cidade' => $w['cidade'],
        'enviadoEm' => iso($w['doc_em']), 'docUrl' => encUrl($w['doc_key']), 'docTipo' => strtolower(pathinfo((string)$w['doc_key'], PATHINFO_EXTENSION))],
        all("SELECT id,nome,documento,nascimento,cidade,doc_key,doc_em FROM enc_workers WHERE doc_status='pendente' AND doc_key IS NOT NULL ORDER BY doc_em LIMIT 200"));
}
function verifDecidir(array $a, array $in): array {
    $w = one('SELECT * FROM enc_workers WHERE id=?', [str($in, 'workerId', 36)]);
    if (!$w || $w['doc_status'] !== 'pendente') throw new ApiError('Nada para analisar neste perfil.', 404);
    $ok = !empty($in['aprovar']); $motivo = str($in, 'motivo', 200);
    if (!$ok && $motivo === '') throw new ApiError('Informe o motivo da recusa (o profissional verá).');
    $doc = (string)$w['doc_key'];
    // o documento é apagado após a análise (LGPD: guardar só o necessário)
    q('UPDATE enc_workers SET cpf=?, doc_status=?, doc_motivo=?, doc_key=NULL WHERE id=?', [$ok ? 1 : (int)$w['cpf'], $ok ? 'aprovado' : 'recusado', $ok ? null : $motivo, $w['id']]);
    if ($doc) discardUploads([$doc]);
    audit($ok ? 'cpf_aprovado' : 'cpf_recusado', ['worker' => $w['id'], 'motivo' => $ok ? null : $motivo], $a);
    bump(); return ['ok' => true];
}

/* ---------- itens do perfil calculados ---------- */
function workerItens(array $w): array {
    $areas = jdec($w['areas'] ?? '[]'); $con = jdec($w['conhecimentos'] ?? '[]'); $ex = jdec($w['experiencias'] ?? '[]');
    return [
        'foto' => !empty($w['foto_url']) ? 1 : 0,
        'cv' => !empty($w['cv_key']) ? 1 : 0,
        'video' => !empty($w['video_key']) ? 1 : 0,
        'expOk' => count($ex) > 0 ? 1 : 0,
        'skills' => (count($areas) + count($con)) > 0 ? 1 : 0,
        'bio' => mb_strlen(trim((string)($w['resumo'] ?? ''))) >= 30 ? 1 : 0,
    ];
}
