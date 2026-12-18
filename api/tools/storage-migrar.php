<?php
declare(strict_types=1);
// Encaixa — migração do armazenamento de imagens (rodar pelo terminal/SSH ou cron da hospedagem).
//
//   php api/tools/storage-migrar.php legado        move as imagens da 4.4.2 (uploads/encaixa) para /storage
//   php api/tools/storage-migrar.php para-s3        copia /storage para o S3 (as chaves são as mesmas)
//   php api/tools/storage-migrar.php conferir       confere se cada imagem registrada existe no destino atual
//   php api/tools/storage-migrar.php orfas          apaga imagens enviadas e nunca salvas (mais de 2 dias)
//
// Para "para-s3": preencha 'storage' => ['s3' => [...]] no config.php mantendo 'driver' => 'local',
// rode a cópia, confira, e só então troque para 'driver' => 's3'.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ENCAIXA', true);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/enc_storage.php';
require __DIR__ . '/../lib/uploads.php';

$cmd = $argv[1] ?? '';
$log = fn(string $m) => fwrite(STDOUT, $m . "\n");

function trocaChave(string $de, string $para): void {
    q('UPDATE enc_workers SET foto_url=? WHERE foto_url=?', [$para, $de]);
    q('UPDATE enc_companies SET logo_url=? WHERE logo_url=?', [$para, $de]);
    foreach (all('SELECT id, fotos FROM enc_workers WHERE fotos LIKE ?', ['%' . $de . '%']) as $w) {
        $f = jdec($w['fotos']);
        foreach ($f as &$x) if (is_array($x) && (($x['u'] ?? '') === $de || ($x['k'] ?? '') === $de)) { unset($x['u']); $x['k'] = $para; }
        unset($x);
        q('UPDATE enc_workers SET fotos=? WHERE id=?', [jenc($f), $w['id']]);
    }
    q('UPDATE enc_uploads SET path=?, attached=1 WHERE path=?', [$para, $de]);
}

switch ($cmd) {
    case 'legado': {
        $n = 0; $falta = 0;
        foreach (all("SELECT path, kind FROM enc_uploads WHERE path LIKE 'uploads/encaixa/%'") as $r) {
            $de = $r['path']; $src = dirname(__DIR__, 2) . '/' . $de;
            if (!is_file($src)) { $falta++; $log("sem arquivo: $de"); continue; }
            $kind = isset(UPLOAD_KINDS[$r['kind']]) ? $r['kind'] : 'trabalho';
            $para = 'encaixa/' . $kind . '/' . substr($de, strlen('uploads/encaixa/'));
            encPut($para, (string)file_get_contents($src), encMime($de));
            trocaChave($de, $para); @unlink($src); $n++;
        }
        bump(); $log("movidas: $n · sem arquivo: $falta");
        break;
    }
    case 'para-s3': {
        $c = s3Cfg(); $n = 0; $err = 0;
        foreach (all("SELECT path FROM enc_uploads WHERE path LIKE 'encaixa/%'") as $r) {
            $f = encLocalFile($r['path']);
            if (!is_file($f)) { $err++; $log('sem arquivo local: ' . $r['path']); continue; }
            try {
                s3Request('PUT', $r['path'], (string)file_get_contents($f), encMime($r['path']));
                q("UPDATE enc_uploads SET driver='s3' WHERE path=?", [$r['path']]); $n++;
            } catch (Throwable $e) { $err++; $log('erro: ' . $r['path'] . ' — ' . $e->getMessage()); }
        }
        $log("copiadas para o bucket {$c['bucket']}: $n · erros: $err");
        $log("Próximo passo: 'conferir' com driver s3 e depois trocar 'driver' => 's3' no config.php. Os arquivos locais ficam como cópia de segurança.");
        break;
    }
    case 'conferir': {
        $ok = 0; $ruim = 0;
        foreach (all('SELECT path FROM enc_uploads') as $r) {
            try { encGet($r['path']); $ok++; } catch (Throwable $e) { $ruim++; $log('faltando: ' . $r['path']); }
        }
        $log('driver ' . encStorageDriver() . " · ok: $ok · faltando: $ruim");
        break;
    }
    case 'orfas': { $log('apagadas: ' . cleanupOrphanUploads(500)); break; }
    default: $log("uso: php api/tools/storage-migrar.php legado | para-s3 | conferir | orfas");
}
