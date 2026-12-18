<?php
declare(strict_types=1);
const API_BUILD = 'anexos-r1';
// Encaixa — API JSON.  Uso: /api/?r=<rota>   (Authorization: Bearer <token>)
define('ENCAIXA', true);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/billing.php';
require __DIR__ . '/lib/webpush.php';
require __DIR__ . '/lib/notify.php';
require __DIR__ . '/lib/migrate.php';
require __DIR__ . '/lib/enc_storage.php';
require __DIR__ . '/lib/uploads.php';
require __DIR__ . '/lib/anexos.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Conecta-Build: ' . API_BUILD);

$route = preg_replace('/[^a-z0-9\/_-]/', '', (string)($_GET['r'] ?? ''));
$in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $route !== 'mp/webhook') {
    $raw = (string)file_get_contents('php://input');
    if (strlen($raw) > 200000) { http_response_code(413); echo '{"error":"Requisição grande demais."}'; exit; }
    $in = jdec($raw, []);
}

function out($data, int $status = 200): never { http_response_code($status); echo jenc($data); finish(); exit; }
function finish(): void {
    // processa notificações pendentes depois de responder (dispensa cron em hospedagem simples)
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try { if (cfg('db')) runJobs(10, 15); } catch (Throwable $e) { error_log('jobs: ' . $e->getMessage()); }
}
function tagList($v, int $max = 30, int $len = 60): array {
    if (!is_array($v)) return []; $o = [];
    foreach ($v as $t) { $t = mb_substr(trim((string)$t), 0, $len); if ($t !== '' && !in_array($t, $o, true)) $o[] = $t; if (count($o) >= $max) break; }
    return $o;
}
function ymd($v): ?string { $v = trim((string)$v); return preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $v) ? (strlen($v) === 7 ? $v . '-01' : $v) : null; }
const REGIMES = ['CLT', 'Temporário', 'PJ', 'Diária', 'Empreitada', 'Autônomo'];
function vagaExtras(array $p, bool $partial): array {
    $set = []; $vals = [];
    $f = function (string $col, $val) use (&$set, &$vals) { $set[] = "$col=?"; $vals[] = $val; };
    if (!$partial || array_key_exists('beneficios', $p)) $f('beneficios', jenc(tagList($p['beneficios'] ?? [], 20, 80)));
    if (!$partial || array_key_exists('regime', $p)) $f('regime', in_array($p['regime'] ?? '', REGIMES, true) ? $p['regime'] : null);
    if (!$partial || array_key_exists('jornada', $p)) $f('jornada', str($p, 'jornada', 120) ?: null);
    if (!$partial || array_key_exists('qtd', $p)) { $q = (int)($p['qtd'] ?? 0); $f('qtd', $q > 0 ? min($q, 500) : null); }
    if (!$partial || array_key_exists('inicioPrev', $p)) $f('inicio_prev', ymd($p['inicioPrev'] ?? ''));
    if (!$partial || array_key_exists('duracao', $p)) $f('duracao', str($p, 'duracao', 60) ?: null);
    if (!$partial || array_key_exists('expMin', $p)) { $e = (int)($p['expMin'] ?? 0); $f('exp_min', $e > 0 ? min($e, 50) : null); }
    if (!$partial || array_key_exists('descricao', $p)) $f('descricao', str($p, 'descricao', 2000));
    if (!$partial || array_key_exists('prazo', $p)) $f('prazo', ymd($p['prazo'] ?? ''));
    return [$set, $vals];
}
/** fecha a vaga (preenchida/cancelada): registra a data e expira propostas pendentes */
function fecharVaga(string $vid, string $status, ?string $motivo = null): void {
    q('UPDATE enc_vacancies SET status=?, fechada_em=?, motivo_cancel=? WHERE id=?', [$status, now(), $motivo, $vid]);
    q("UPDATE enc_proposals SET status='expirada', respondida_em=? WHERE vacancy_id=? AND status='enviada'", [now(), $vid]);
}
/** contratação: fecha a vaga só quando todas as posições forem preenchidas (dentro de tx) */
function registrarContratacao(string $wid, string $vid): int {
    $n = q(insertIgnore() . ' INTO enc_interests(type,worker_id,vacancy_id,created_at) VALUES(\'hired\',?,?,?)', [$wid, $vid, now()])->rowCount();
    if ($n) {
        $cap = max(1, (int)(one('SELECT qtd FROM enc_vacancies WHERE id=?', [$vid])['qtd'] ?? 1));
        $h = (int)one('SELECT COUNT(*) n FROM enc_interests WHERE type=\'hired\' AND vacancy_id=?', [$vid])['n'];
        if ($h >= $cap) fecharVaga($vid, 'preenchida');
    }
    return $n;
}
function ownObra(array $u, string $id): array { $o = one('SELECT * FROM enc_obras WHERE id=?', [$id]); if (!$o) throw new ApiError('Obra não encontrada.', 404); ownCompany($u, $o['company_id']); return $o; }
function obraFields(array $in): array {
    $st = in_array($in['status'] ?? '', ['prevista', 'andamento', 'concluida'], true) ? $in['status'] : 'andamento';
    $nome = str($in, 'nome', 160); $cid = str($in, 'cidade', 120);
    if (!$nome || !$cid) throw new ApiError('Informe nome e cidade da obra.');
    return [$nome, $cid, $st, ymd($in['inicio'] ?? ''), ymd($in['fim'] ?? ''), jenc(tagList($in['areas'] ?? [])), str($in, 'descricao', 1500)];
}
function needPost(): void { if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new ApiError('Método não permitido.', 405); }

/* avaliações: empresa→profissional só para empresas; profissional→empresa só para profissionais (autor anônimo) */
function reviewsFor(bool $admin, array $myC, array $myW): array {
    $tipos = $admin ? ['worker', 'company'] : array_merge($myC ? ['worker'] : [], $myW ? ['company'] : []);
    if (!$tipos) return [];
    $in = implode(',', array_fill(0, count($tipos), '?'));
    $rows = all("SELECT r.*, c.nome AS autor_nome FROM enc_reviews r LEFT JOIN enc_companies c ON c.id=r.autor_id AND r.autor_tipo='company' WHERE r.alvo_tipo IN ($in) ORDER BY r.created_at DESC LIMIT 2000", $tipos);
    return array_map(fn($r) => ['id' => (string)$r['id'], 'alvo' => $r['alvo_tipo'], 'alvoId' => $r['alvo_id'], 'vacancyId' => $r['vacancy_id'], 'nota' => (int)$r['nota'],
        'tags' => jdec($r['tags']), 'comentario' => (string)$r['comentario'], 'createdAt' => iso($r['created_at']),
        'autor' => $r['autor_tipo'] === 'company' ? ($r['autor_nome'] ?: 'Empresa') : 'Profissional verificado',
        'mine' => in_array($r['autor_id'], array_merge($myC, $myW), true)], $rows);
}

/* ---------------- snapshot com privacidade aplicada no servidor ---------------- */
function snapshot(?array $u): array {
    $admin = $u && $u['is_admin'];
    $myC = myCompanyIds($u); $myW = myWorkerIds($u);
    $vac = all('SELECT * FROM enc_vacancies ORDER BY created_at');
    $vacCo = array_column($vac, 'company_id', 'id');
    $ints = all('SELECT type,worker_id,vacancy_id,created_at FROM enc_interests');
    // pares (empresa, trabalhador) desbloqueados
    $pair = [];
    foreach ($ints as $i) if ($i['type'] === 'contact' && isset($vacCo[$i['vacancy_id']])) $pair[$vacCo[$i['vacancy_id']] . '|' . $i['worker_id']] = true;
    // O pedido confirmado também comprova o desbloqueio, mesmo se o vínculo legado estiver ausente.
    $paidContacts = all("SELECT DISTINCT company_id,ref_worker FROM enc_payment_orders WHERE tipo='servico' AND item='contato' AND status='confirmado' AND ref_worker<>''");
    foreach ($paidContacts as $p) $pair[$p['company_id'] . '|' . $p['ref_worker']] = true;
    $contactReleases = [];
    foreach ($pair as $key => $_) {
        [$cid, $wid] = explode('|', $key, 2);
        if ($admin || in_array($cid, $myC, true) || in_array($wid, $myW, true)) $contactReleases[] = ['companyId' => $cid, 'workerId' => $wid];
    }
    $seeWorker = function (array $w) use ($admin, $myC, $myW, $pair) {
        if ($admin || in_array($w['id'], $myW, true)) return true;
        foreach ($myC as $c) if (isset($pair[$c . '|' . $w['id']])) return true;
        return false;
    };
    $seeCoTel = function (array $c) use ($admin, $myC, $myW, $pair) {
        if ($admin || in_array($c['id'], $myC, true)) return true;
        foreach ($myW as $w) if (isset($pair[$c['id'] . '|' . $w])) return true;
        return false;
    };
    $seeCoRating = $admin || (bool)$myW;   // avaliações de empresas: só profissionais
    $seeWRating = $admin || (bool)$myC;    // avaliações de profissionais: só empresas
    // Identidade recíproca após match confirmado ou desbloqueio de contato.
    $hideCo = fn(array $c) => !$seeCoTel($c) && !$myC;
    $companies = array_map(function ($c) use ($admin, $myC, $seeCoTel, $seeCoRating, $hideCo) {
        $own = $admin || in_array($c['id'], $myC, true); $h = $hideCo($c); $mk = fn($t) => $h ? maskName($t, $c['nome']) : (string)$t;
        return ['id' => $c['id'], 'userId' => $c['user_id'], 'nome' => $h ? initials($c['nome']) : $c['nome'], 'nomePublico' => initials($c['nome']), 'oculto' => $h, 'cidade' => $c['cidade'],
            'rating' => $seeCoRating ? (float)$c['rating'] : null, 'nAval' => $seeCoRating ? (int)$c['n_aval'] : null,
            'segmento' => $c['segmento'], 'porte' => $c['porte'], 'fundacao' => $c['fundacao'] ? (int)$c['fundacao'] : null, 'site' => $h ? null : $c['site'], 'sobre' => $mk($c['sobre']),
            'areas' => jdec($c['areas']), 'certificacoes' => array_map($mk, jdec($c['certificacoes'])),
            'marcos' => array_map(fn($m) => ['ano' => $m['ano'] ?? null, 'titulo' => $mk($m['titulo'] ?? ''), 'descricao' => $mk($m['descricao'] ?? '')], jdec($c['marcos'])),
            'resp' => ['nome' => $h ? ($c['resp_nome'] ? initials($c['resp_nome']) : null) : $c['resp_nome'], 'cargo' => $c['resp_cargo'], 'formacao' => $c['resp_formacao'], 'registro' => $h ? null : $c['resp_registro'],
                'exp' => $c['resp_exp'] === null ? null : (int)$c['resp_exp'], 'sobre' => $h ? maskName(maskName($c['resp_sobre'], $c['nome']), (string)$c['resp_nome']) : (string)$c['resp_sobre']],
            'logoUrl' => $h ? null : encUrl($c['logo_url'] ?? null), 'logoKey' => $h ? null : ($c['logo_url'] ?? null),
            'contatoLiberado' => $seeCoTel($c), 'tel' => $seeCoTel($c) ? $c['tel'] : null,
            'plano' => $own ? $c['plano'] : null, 'planoAte' => $own ? iso($c['plano_ate']) : null, 'planoSaldo' => $own ? (int)$c['plano_saldo'] : 0, 'creditos' => $own ? (int)$c['creditos'] : 0, 'metaDias' => $own && $c['meta_dias'] !== null ? (int)$c['meta_dias'] : null];
    }, all('SELECT * FROM enc_companies ORDER BY created_at'));
    $coById = []; foreach (all('SELECT id,nome FROM enc_companies') as $x) $coById[$x['id']] = $x;
    $workers = array_map(function ($w) use ($seeWorker, $seeWRating, $admin, $myW) {
        $ok = $seeWorker($w); $dono = $admin || in_array($w['id'], $myW, true); $it = workerItens($w); $mw = fn($t) => $ok ? (string)$t : maskName($t, $w['nome']);
        return ['id' => $w['id'], 'userId' => $w['user_id'], 'nome' => $ok ? $w['nome'] : null, 'nomePublico' => pubName($w['nome']), 'funcao' => $w['funcao'], 'cidade' => $w['cidade'],
            'exp' => (int)$w['exp'], 'disponibilidade' => $w['disponibilidade'], 'pretensao' => (float)$w['pretensao'], 'tel' => $ok ? $w['tel'] : null,
            'fotoUrl' => $ok ? encUrl($w['foto_url'] ?? null) : null, 'fotoKey' => $ok ? ($w['foto_url'] ?? null) : null,
            'cpf' => (int)$w['cpf'], 'telVerif' => (int)$w['tel_verif'],
            // itens do perfil calculados do que existe de fato (ninguém marca à mão)
            'foto' => $it['foto'], 'cv' => $it['cv'], 'video' => $it['video'], 'expOk' => $it['expOk'], 'skills' => $it['skills'], 'bio' => $it['bio'],
            'cvUrl' => $ok ? encUrl($w['cv_key'] ?? null) : null, 'videoUrl' => $ok ? encUrl($w['video_key'] ?? null) : null,
            'videoTipo' => $ok && !empty($w['video_key']) ? encMime((string)$w['video_key']) : null,
            'docStatus' => $dono ? ($w['doc_status'] ?? null) : null, 'docMotivo' => $dono ? ($w['doc_motivo'] ?? null) : null,
            'rating' => $seeWRating ? (float)$w['rating'] : null, 'nAval' => $seeWRating ? (int)$w['n_aval'] : null, 'compar' => (int)$w['compar'], 'concl' => (int)$w['concl'],
            'fotos' => fotosOut(jdec($w['fotos'])), 'endossos' => jdec($w['endossos']), 'indicadoPor' => $ok ? (string)$w['indicado_por'] : '',
            'mudanca' => $w['mudanca'],
            // Identificação completa: só o próprio profissional, o admin e empresas com contato liberado (match ou desbloqueio).
            'documento' => $ok ? $w['documento'] : null, 'nascimento' => $ok ? $w['nascimento'] : null, 'email' => $ok ? ($w['user_email'] ?? null) : null,
            'creditos' => $dono ? (int)$w['creditos'] : 0,
            'pendente' => $dono ? array_keys(array_filter(['documento' => !$w['documento'], 'nascimento' => !$w['nascimento'], 'mudanca' => !$w['mudanca']])) : [],
            'resumo' => $mw($w['resumo']), 'areas' => jdec($w['areas']), 'conhecimentos' => jdec($w['conhecimentos']), 'experiencias' => jdec($w['experiencias']), 'cursos' => jdec($w['cursos'])];
    }, all('SELECT w.*, u.email AS user_email FROM enc_workers w LEFT JOIN enc_users u ON u.id=w.user_id ORDER BY w.created_at'));
    $inC = fn(string $col) => $admin ? '1=1' : ($myC ? "$col IN (" . implode(',', array_fill(0, count($myC), '?')) . ')' : '1=0');
    $pC = $admin ? [] : $myC;
    $walletWhere = $admin ? '1=1' : '(' . $inC('company_id') . ($myW ? ' OR payer_worker_id IN (' . implode(',',array_fill(0,count($myW),'?')) . ')' : '') . ')';
    $walletParams = $admin ? [] : array_merge($pC,$myW);
    $orders = array_map(fn($o) => ['id' => $o['code'], 'companyId' => $o['company_id'], 'payerWorkerId' => $o['payer_worker_id'] ?: null, 'tipo' => $o['tipo'], 'item' => $o['item'],
        'ref' => ['vacancyId' => $o['ref_vacancy'] ?: null, 'workerId' => $o['ref_worker'] ?: null], 'valor' => (float)$o['valor'], 'descricao' => $o['descricao'], 'meio' => $o['meio'],
        'status' => $o['status'], 'createdAt' => iso($o['created_at']), 'confirmedAt' => iso($o['confirmed_at']), 'confirmedBy' => $o['confirmed_by_email'], 'canceledAt' => iso($o['canceled_at']), 'motivo' => $o['motivo']],
        all('SELECT * FROM enc_payment_orders WHERE ' . $walletWhere . ' ORDER BY created_at DESC LIMIT 300', $walletParams));
    $ledger = array_map(fn($l) => ['id' => (string)$l['id'], 'companyId' => $l['company_id'], 'payerWorkerId' => $l['payer_worker_id'] ?: null, 'fonte' => $l['fonte'], 'delta' => (int)$l['delta'], 'saldo' => $l['saldo'] === null ? null : (int)$l['saldo'],
        'motivo' => $l['motivo'], 'actor' => $l['actor_email'] ?: 'sistema', 'at' => iso($l['at'])], all('SELECT * FROM enc_credit_ledger WHERE ' . $walletWhere . ' ORDER BY id DESC LIMIT 400', $walletParams));
    $mineMsg = $admin ? ['1=1', []] : (function () use ($myC, $myW) {
        $c = []; $p = [];
        if ($myC) { $c[] = 'company_id IN (' . implode(',', array_fill(0, count($myC), '?')) . ')'; $p = array_merge($p, $myC); }
        if ($myW) { $c[] = 'worker_id IN (' . implode(',', array_fill(0, count($myW), '?')) . ')'; $p = array_merge($p, $myW); }
        return [$c ? implode(' OR ', $c) : '1=0', $p];
    })();
    $messages = array_map(fn($m) => ['id' => $m['id'], 'companyId' => $m['company_id'], 'workerId' => $m['worker_id'], 'vacancyId' => $m['vacancy_id'], 'from' => $m['from_role'], 'body' => $m['body'], 'createdAt' => iso($m['created_at'])],
        all('SELECT * FROM enc_messages WHERE ' . $mineMsg[0] . ' ORDER BY created_at LIMIT 2000', $mineMsg[1]));
    $notif = setting('notif'); $notif['vapid'] = cfg('vapid.public', '');
    $snap = [
        'companies' => $companies, 'workers' => $workers, 'contactReleases' => $contactReleases, 'build' => API_BUILD,
        'vacancies' => array_map(fn($v) => ['id' => $v['id'], 'companyId' => $v['company_id'], 'funcao' => $v['funcao'], 'cidade' => $v['cidade'], 'salario' => (float)$v['salario'], 'req' => (string)$v['req'],
            'guarantee' => (int)$v['guarantee'], 'urgente' => (int)$v['urgente'], 'status' => $v['status'], 'areas' => jdec($v['areas']), 'obraId' => $v['obra_id'],
            'beneficios' => jdec($v['beneficios']), 'regime' => $v['regime'], 'jornada' => $v['jornada'], 'qtd' => $v['qtd'] === null ? null : (int)$v['qtd'], 'inicioPrev' => $v['inicio_prev'],
            'duracao' => $v['duracao'], 'expMin' => $v['exp_min'] === null ? null : (int)$v['exp_min'], 'descricao' => (string)$v['descricao'], 'prazo' => $v['prazo'], 'fechadaEm' => iso($v['fechada_em']), 'motivoCancel' => $v['motivo_cancel'], 'createdAt' => iso($v['created_at'])], $vac),
        'obras' => array_map(function ($o) use ($companies, $coById) { $hid = false; foreach ($companies as $c) if ($c['id'] === $o['company_id']) $hid = $c['oculto'];
            $nm = $coById[$o['company_id']]['nome'] ?? '';
            return ['id' => $o['id'], 'companyId' => $o['company_id'], 'nome' => $hid ? maskName($o['nome'], $nm) : $o['nome'], 'cidade' => $o['cidade'], 'status' => $o['status'], 'inicio' => $o['inicio'], 'fim' => $o['fim'],
            'areas' => jdec($o['areas']), 'descricao' => $hid ? maskName($o['descricao'], $nm) : (string)$o['descricao'], 'createdAt' => iso($o['created_at'])]; }, all('SELECT * FROM enc_obras ORDER BY created_at')),
        'reviews' => reviewsFor($admin, $myC, $myW),
        'interests' => array_map(fn($i) => ['type' => $i['type'], 'workerId' => $i['worker_id'], 'vacancyId' => $i['vacancy_id'], 'createdAt' => iso($i['created_at'])], $ints),
        'favorites' => array_map(fn($f) => ['companyId' => $f['company_id'], 'workerId' => $f['worker_id']], all('SELECT * FROM enc_favorites WHERE ' . $inC('company_id'), $pC)),
        'settings' => ['billing' => setting('billing'), 'notif' => $notif],
        'orders' => $orders, 'ledger' => $ledger, 'messages' => $messages,
        'proposals' => array_map(fn($r) => ['id' => $r['id'], 'companyId' => $r['company_id'], 'vacancyId' => $r['vacancy_id'], 'workerId' => $r['worker_id'], 'salario' => (float)$r['salario'],
            'inicio' => $r['inicio'], 'mensagem' => (string)$r['mensagem'], 'status' => $r['status'], 'motivo' => $r['motivo'], 'createdAt' => iso($r['created_at']), 'respondidaEm' => iso($r['respondida_em'])],
            $admin ? all('SELECT * FROM enc_proposals ORDER BY created_at DESC LIMIT 3000') : array_merge(
                $myC ? all('SELECT * FROM enc_proposals WHERE company_id IN (' . implode(',', array_fill(0, count($myC), '?')) . ') ORDER BY created_at DESC LIMIT 3000', $myC) : [],
                $myW ? all('SELECT * FROM enc_proposals WHERE worker_id IN (' . implode(',', array_fill(0, count($myW), '?')) . ') ORDER BY created_at DESC LIMIT 500', $myW) : [])),
        'audit' => [], 'webhooks' => [], 'webhookLog' => [], 'isAdmin' => (bool)$admin, 'stamp' => stamp(),
    ];
    $hid = []; foreach ($companies as $c) if ($c['oculto']) $hid[$c['id']] = $coById[$c['id']]['nome'] ?? '';
    foreach ($snap['vacancies'] as &$vv) if (isset($hid[$vv['companyId']])) { $n = $hid[$vv['companyId']];
        $vv['req'] = maskName($vv['req'], $n); $vv['descricao'] = maskName($vv['descricao'], $n); $vv['jornada'] = maskName((string)$vv['jornada'], $n);
        $vv['beneficios'] = array_map(fn($b) => maskName($b, $n), $vv['beneficios']); }
    unset($vv);
    if ($admin) {
        $snap['audit'] = array_map(fn($a) => ['id' => (string)$a['id'], 'action' => $a['action'], 'detail' => jdec($a['detail']), 'actor' => $a['actor_email'] ?: 'sistema', 'at' => iso($a['at'])], all('SELECT * FROM enc_audit_log ORDER BY id DESC LIMIT 300'));
        $snap['webhooks'] = array_map(fn($w) => ['id' => $w['id'], 'url' => $w['url'], 'eventos' => jdec($w['eventos']), 'secret' => $w['secret'], 'ativo' => (bool)$w['ativo'], 'createdAt' => iso($w['created_at'])], all('SELECT * FROM enc_webhook_endpoints ORDER BY created_at'));
        $snap['webhookLog'] = array_map(fn($l) => ['at' => iso($l['at']), 'url' => $l['url'], 'evento' => $l['evento'], 'ok' => (bool)$l['ok'], 'status' => $l['status_code'], 'erro' => $l['erro']], all('SELECT * FROM enc_webhook_deliveries ORDER BY id DESC LIMIT 60'));
    }
    return $snap;
}

/* ---------------- rotas ---------------- */
try {
    if (cfg('db')) ensureSchema();
    switch ($route) {
        case 'health':
            $ok = false; try { $ok = (bool)cfg('db') && one('SELECT k FROM enc_settings LIMIT 1') !== null; } catch (Throwable $e) {}
            $sv = null; if ($ok) { try { $sv = one("SELECT v FROM enc_meta WHERE k='schema'")['v'] ?? null; } catch (Throwable $e) {} }
            out(['ok' => true, 'installed' => $ok, 'version' => APP_VERSION, 'schema' => $sv, 'build' => API_BUILD, 'storage' => encStorageStatus()]);
        case 'stamp': out(['stamp' => stamp()]);
        case 'data': {
            $u = currentUser();
            // Uma sessão inválida deve pedir novo login, em vez de devolver silenciosamente os nomes mascarados.
            if (!$u && (bearer() !== '' || ($_SERVER['HTTP_X_ENCAIXA_SESSION'] ?? '') === '1')) throw new ApiError('Sua sessão expirou. Entre novamente para visualizar os dados liberados.', 401);
            out(snapshot($u));
        }

        case 'auth/signup': {
            needPost();
            $email = strtolower(str($in, 'email', 190)); $pass = (string)($in['pass'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ApiError('Informe um e-mail válido.');
            if (strlen($pass) < 8) throw new ApiError('A senha precisa de ao menos 8 caracteres.');
            if (one('SELECT 1 x FROM enc_users WHERE email=?', [$email])) throw new ApiError('Já existe conta com este e-mail.');
            $id = uuid(); q('INSERT INTO enc_users(id,email,pass_hash,is_admin,created_at) VALUES(?,?,?,0,?)', [$id, $email, password_hash($pass, PASSWORD_DEFAULT), now()]);
            out(['token' => newSession($id), 'user' => ['id' => $id, 'email' => $email, 'isAdmin' => false]]);
        }
        case 'auth/login': {
            needPost();
            $email = strtolower(str($in, 'email', 190)); $pass = (string)($in['pass'] ?? '');
            $fails = one('SELECT COUNT(*) n FROM enc_login_attempts WHERE (email=? OR ip=?) AND at>?', [$email, clientIp(), gmdate('Y-m-d H:i:s', time() - 900)]);
            if ((int)$fails['n'] >= 10) throw new ApiError('Muitas tentativas. Tente em 15 minutos.', 429);
            $u = one('SELECT * FROM enc_users WHERE email=?', [$email]);
            if (!$u || !password_verify($pass, $u['pass_hash'])) {
                q('INSERT INTO enc_login_attempts(email,ip,at) VALUES(?,?,?)', [$email, clientIp(), now()]);
                usleep(300000); throw new ApiError('E-mail ou senha incorretos.', 401);
            }
            if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) q('UPDATE enc_users SET pass_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            q('DELETE FROM enc_sessions WHERE expires_at<?', [now()]);
            out(['token' => newSession($u['id']), 'user' => ['id' => $u['id'], 'email' => $u['email'], 'isAdmin' => (int)$u['is_admin'] === 1]]);
        }
        case 'auth/logout': { needPost(); $t = bearer(); if ($t) q('DELETE FROM enc_sessions WHERE token_hash=?', [hash('sha256', $t)]); out(['ok' => true]); }
        case 'auth/me': { $u = currentUser(); out(['user' => $u ? ['id' => $u['id'], 'email' => $u['email'], 'isAdmin' => $u['is_admin']] : null]); }

        case 'worker/create': {
            needPost(); $u = requireUser();
            if (myWorkerIds($u) || myCompanyIds($u)) throw new ApiError('Esta conta já tem um perfil.');
            $nome = str($in, 'nome', 160); $funcao = str($in, 'funcao', 120); $tel = str($in, 'tel', 40);
            if (!$nome || !$funcao || strlen(preg_replace('/\D/', '', $tel)) < 10) throw new ApiError('Preencha nome, função e um telefone válido.');
            if (empty($in['lgpd'])) throw new ApiError('Aceite os Termos para continuar.');
            $doc = cpfValido(str($in, 'documento', 20)); if (!$doc) throw new ApiError('CPF inválido.');
            $nasc = nascValido(str($in, 'nascimento', 10)); if (!$nasc) throw new ApiError('Data de nascimento inválida.');
            $mud = in_array($in['mudanca'] ?? '', MUDANCA, true) ? $in['mudanca'] : null; if (!$mud) throw new ApiError('Informe se aceita mudar de cidade.');
            if (one('SELECT 1 x FROM enc_workers WHERE documento=?', [$doc])) throw new ApiError('Este CPF já está cadastrado.');
            $id = uuid();
            tx(function () use ($id,$u,$nome,$funcao,$in,$tel,$doc,$nasc,$mud) {
            q('INSERT INTO enc_workers(id,user_id,nome,funcao,cidade,exp,disponibilidade,pretensao,tel,fotos,endossos,indicado_por,documento,nascimento,mudanca,created_at) VALUES(?,?,?,?,?,?,?,?,?,\'[]\',\'[]\',?,?,?,?,?)',
              [$id, $u['id'], $nome, $funcao, str($in, 'cidade', 120), max(0, (int)($in['exp'] ?? 0)), str($in, 'disponibilidade', 40) ?: 'Imediata', max(0, (float)($in['pretensao'] ?? 0)), $tel, str($in, 'indicadoPor', 160), $doc, $nasc, $mud, now()]);
            $b = setting('billing'); $ini = workerCreditsEnabled($b) ? max(0,(int)$b['workerCredits']['iniciais']) : 0;
            if ($ini) workerCreditChange(['id'=>$id,'creditos'=>0],$ini,'Créditos de boas-vindas',null,null);
            });
            audit('consentimento.lgpd', ['perfil' => 'trabalhador', 'id' => $id], $u); bump(); out(['id' => $id]);
        }
        case 'worker/update': {
            needPost(); $u = requireUser(); $id = str($in, 'id', 36);
            $w = one('SELECT * FROM enc_workers WHERE id=?', [$id]);
            if (!$w || ($w['user_id'] !== $u['id'] && !$u['is_admin'])) throw new ApiError('NAO_AUTORIZADO', 403);
            $p = $in['patch'] ?? []; $set = []; $vals = [];
            $descartar = [];
            // foto de perfil (chave do armazenamento): marca/desmarca o item "Foto de perfil" sozinho
            $fk = array_key_exists('fotoKey', $p) ? (string)$p['fotoKey'] : (array_key_exists('fotoUrl', $p) && ((string)$p['fotoUrl'] === '' || encIsKey((string)$p['fotoUrl'])) ? (string)$p['fotoUrl'] : null);
            unset($p['fotoUrl'], $p['fotoKey']);
            if ($fk !== null) {
                $atual = (string)($w['foto_url'] ?? ''); $nova = validUploadKey($u, $fk, [$atual], ['perfil']);
                $set[] = 'foto_url=?'; $vals[] = $nova ?: null; $set[] = 'foto=?'; $vals[] = $nova ? 1 : 0; unset($p['foto']);
                if ($atual && $atual !== $nova) $descartar[] = $atual;
            }
            $allow = ['nome' => 160, 'funcao' => 120, 'cidade' => 120, 'disponibilidade' => 40, 'tel' => 40];
            foreach ($allow as $k => $max) if (array_key_exists($k, $p)) { $set[] = "$k=?"; $vals[] = mb_substr(trim((string)$p[$k]), 0, $max); }
            foreach (['exp' => 'exp', 'pretensao' => 'pretensao'] as $k => $col) if (array_key_exists($k, $p)) { $set[] = "$col=?"; $vals[] = max(0, (float)$p[$k]); }
            // foto, cv, vídeo, habilidades e apresentação NÃO são marcados pelo usuário: saem dos dados (workerItens)
            if (array_key_exists('tel', $p) && preg_replace('/\D/', '', (string)$p['tel']) !== preg_replace('/\D/', '', (string)$w['tel'])) { $set[] = 'tel_verif=?'; $vals[] = 0; }
            if (array_key_exists('mudanca', $p)) { if (!in_array($p['mudanca'], MUDANCA, true)) throw new ApiError('Opção de mudança inválida.'); $set[] = 'mudanca=?'; $vals[] = $p['mudanca']; }
            if (array_key_exists('documento', $p) && (!$w['documento'] || $u['is_admin'])) { $doc = cpfValido((string)$p['documento']); if (!$doc) throw new ApiError('CPF inválido.');
                if (one('SELECT 1 x FROM enc_workers WHERE documento=? AND id<>?', [$doc, $id])) throw new ApiError('Este CPF já está cadastrado.'); $set[] = 'documento=?'; $vals[] = $doc; }
            if (array_key_exists('nascimento', $p) && (!$w['nascimento'] || $u['is_admin'])) { $n = nascValido((string)$p['nascimento']); if (!$n) throw new ApiError('Data de nascimento inválida.'); $set[] = 'nascimento=?'; $vals[] = $n; }
            if (array_key_exists('resumo', $p)) { $set[] = 'resumo=?'; $vals[] = mb_substr(trim((string)$p['resumo']), 0, 2000); }
            foreach (['areas', 'conhecimentos'] as $k) if (array_key_exists($k, $p)) { $set[] = "$k=?"; $vals[] = jenc(tagList($p[$k])); }
            if (array_key_exists('cursos', $p)) { $set[] = 'cursos=?'; $vals[] = jenc(tagList($p['cursos'], 20, 160)); }
            if (array_key_exists('experiencias', $p) && is_array($p['experiencias'])) { $ex = [];
                foreach (array_slice($p['experiencias'], 0, 20) as $e) { if (!is_array($e)) continue; $x = ['empresa' => str($e, 'empresa', 120), 'funcao' => str($e, 'funcao', 120), 'inicio' => str($e, 'inicio', 7), 'fim' => str($e, 'fim', 7), 'descricao' => str($e, 'descricao', 400)]; if ($x['empresa'] || $x['funcao']) $ex[] = $x; }
                $set[] = 'experiencias=?'; $vals[] = jenc($ex); }
            if (array_key_exists('fotos', $p) && is_array($p['fotos'])) {
                $antes = jdec($w['fotos']); $fotos = sanitizeFotos($u, $p['fotos'], $antes);
                $set[] = 'fotos=?'; $vals[] = jenc($fotos); $descartar = array_merge($descartar, array_diff(fotoPaths($antes), fotoPaths($fotos)));
            }
            // cpf/telefone verificados, nota, comparecimento: só por processos da plataforma
            if ($set) { $vals[] = $id; q('UPDATE enc_workers SET ' . implode(',', $set) . ' WHERE id=?', $vals); bump(); discardUploads($descartar); }
            out(['ok' => true]);
        }
        case 'company/create': {
            needPost(); $u = requireUser();
            if (myWorkerIds($u) || myCompanyIds($u)) throw new ApiError('Esta conta já tem um perfil.');
            $nome = str($in, 'nome', 160); $tel = str($in, 'tel', 40);
            if (!$nome || strlen(preg_replace('/\D/', '', $tel)) < 10) throw new ApiError('Informe o nome da empresa e um WhatsApp válido.');
            if (empty($in['lgpd'])) throw new ApiError('Aceite os Termos para continuar.');
            $ini = max(0, (int)(setting('billing')['creditosIniciais'] ?? 0)); $id = uuid();
            q('INSERT INTO enc_companies(id,user_id,nome,cidade,tel,rating,n_aval,plano_saldo,creditos,created_at) VALUES(?,?,?,?,?,5,0,0,?,?)', [$id, $u['id'], $nome, str($in, 'cidade', 120), $tel, $ini, now()]);
            if ($ini) ledger(['id' => $id], 'creditos', $ini, $ini, 'Créditos de boas-vindas', null, null);
            audit('consentimento.lgpd', ['perfil' => 'empresa', 'id' => $id], $u); bump(); out(['id' => $id]);
        }
        case 'company/update': {
            needPost(); $u = requireUser(); $id = str($in, 'id', 36); tx(fn() => ownCompany($u, $id)); $p = $in['patch'] ?? []; $set = []; $vals = [];
            foreach (['nome' => 160, 'cidade' => 120, 'tel' => 40, 'segmento' => 120, 'porte' => 40, 'resp_nome' => 160, 'resp_cargo' => 120, 'resp_formacao' => 200, 'resp_registro' => 80] as $k => $max)
                if (array_key_exists($k, $p)) { $v = mb_substr(trim((string)$p[$k]), 0, $max); if (in_array($k, ['nome', 'cidade'], true) && $v === '') continue; $set[] = "$k=?"; $vals[] = $v; }
            foreach (['sobre' => 2000, 'resp_sobre' => 1500] as $k => $max) if (array_key_exists($k, $p)) { $set[] = "$k=?"; $vals[] = mb_substr(trim((string)$p[$k]), 0, $max); }
            foreach (['fundacao', 'resp_exp'] as $k) if (array_key_exists($k, $p)) { $n = (int)$p[$k]; $set[] = "$k=?"; $vals[] = $n > 0 ? $n : null; }
            if (array_key_exists('metaDias', $p)) { $n = (int)$p['metaDias']; if ($n < 0 || $n > 365) throw new ApiError('Prazo padrão: de 1 a 365 dias.'); $set[] = 'meta_dias=?'; $vals[] = $n ?: null; }
            if (array_key_exists('site', $p)) { $site = trim((string)$p['site']); if ($site !== '' && !preg_match('#^https?://#i', $site)) $site = 'https://' . $site;
                if ($site !== '' && !filter_var($site, FILTER_VALIDATE_URL)) throw new ApiError('Site inválido.'); $set[] = 'site=?'; $vals[] = mb_substr($site, 0, 200); }
            if (array_key_exists('areas', $p)) { $set[] = 'areas=?'; $vals[] = jenc(tagList($p['areas'])); }
            $descartarLogo = [];
            $lk = array_key_exists('logoKey', $p) ? (string)$p['logoKey'] : (array_key_exists('logoUrl', $p) && ((string)$p['logoUrl'] === '' || encIsKey((string)$p['logoUrl'])) ? (string)$p['logoUrl'] : null);
            if ($lk !== null) { $cAtual = one('SELECT logo_url FROM enc_companies WHERE id=?', [$id]); $atual = (string)($cAtual['logo_url'] ?? '');
                $nova = validUploadKey($u, $lk, [$atual], ['logo']); $set[] = 'logo_url=?'; $vals[] = $nova ?: null; if ($atual && $atual !== $nova) $descartarLogo[] = $atual; }
            if (array_key_exists('certificacoes', $p)) { $set[] = 'certificacoes=?'; $vals[] = jenc(tagList($p['certificacoes'], 20, 120)); }
            if (array_key_exists('marcos', $p) && is_array($p['marcos'])) { $mk = [];
                foreach (array_slice($p['marcos'], 0, 50) as $m) { if (!is_array($m)) continue; $x = ['ano' => (int)($m['ano'] ?? 0) ?: null, 'titulo' => str($m, 'titulo', 140), 'descricao' => str($m, 'descricao', 400)]; if ($x['titulo']) $mk[] = $x; }
                usort($mk, fn($a, $b) => ($b['ano'] ?? 0) <=> ($a['ano'] ?? 0)); $set[] = 'marcos=?'; $vals[] = jenc($mk); }
            if ($set) { $vals[] = $id; q('UPDATE enc_companies SET ' . implode(',', $set) . ' WHERE id=?', $vals); bump(); discardUploads($descartarLogo); }
            out(['ok' => true]);
        }
        case 'upload/image': {   // multipart: file + kind (perfil | logo | trabalho | projeto)
            needPost(); $u = requireUser(); out(saveImageUpload($u, (string)($_POST['kind'] ?? '')));
        }
        case 'anexo/inicio': { needPost(); $u = requireUser(); out(anexoInicio($u, $in)); }
        case 'anexo/parte': { needPost(); $u = requireUser(); out(anexoParte($u)); }   // multipart: id, offset, parte
        case 'anexo/fim': { needPost(); $u = requireUser(); out(anexoFim($u, $in)); }
        case 'anexo/remover': { needPost(); $u = requireUser(); out(anexoRemover($u, $in)); }
        case 'tel/codigo': { needPost(); $u = requireUser(); out(telCodigo($u)); }
        case 'tel/confirmar': { needPost(); $u = requireUser(); out(telConfirmar($u, $in)); }
        case 'admin/verificacoes': { requireAdmin(); out(['itens' => verifLista()]); }
        case 'admin/verificacao': { needPost(); $a = requireAdmin(); out(verifDecidir($a, $in)); }
        case 'upload/rotate': {   // {key, graus: 90 | -90 | 180} → nova imagem girada
            needPost(); $u = requireUser(); out(rotateUpload($u, (string)($in['key'] ?? ''), (int)($in['graus'] ?? 0)));
        }
        case 'obra/create': {
            needPost(); $u = requireUser(); $co = tx(fn() => ownCompany($u, str($in, 'companyId', 36))); $f = obraFields($in); $id = uuid();
            q('INSERT INTO enc_obras(id,company_id,nome,cidade,status,inicio,fim,areas,descricao,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)', array_merge([$id, $co['id']], $f, [now()]));
            if ($f[2] !== 'concluida') enqueueEvent('obra.publicada', ['obra_id' => $id]);
            bump(); out(['id' => $id]);
        }
        case 'obra/update': {
            needPost(); $u = requireUser(); $o = ownObra($u, str($in, 'id', 36)); $f = obraFields(array_merge($o, ['areas' => jdec($o['areas'])], (array)($in['patch'] ?? [])));
            q('UPDATE enc_obras SET nome=?,cidade=?,status=?,inicio=?,fim=?,areas=?,descricao=? WHERE id=?', array_merge($f, [$o['id']])); bump(); out(['ok' => true]);
        }
        case 'obra/delete': {
            needPost(); $u = requireUser(); $o = ownObra($u, str($in, 'id', 36));
            tx(function () use ($o) { q('UPDATE enc_vacancies SET obra_id=NULL WHERE obra_id=?', [$o['id']]); q('DELETE FROM enc_obras WHERE id=?', [$o['id']]); }); bump(); out(['ok' => true]);
        }
        case 'vacancy/create': {
            needPost(); $u = requireUser(); $co = tx(fn() => ownCompany($u, str($in, 'companyId', 36)));
            $funcao = str($in, 'funcao', 120); $sal = (float)($in['salario'] ?? 0);
            if (!$funcao || $sal <= 0) throw new ApiError('Preencha função e salário.');
            $id = uuid();
            $obra = str($in, 'obraId', 36); if ($obra && !one('SELECT 1 x FROM enc_obras WHERE id=? AND company_id=?', [$obra, $co['id']])) $obra = '';
            q('INSERT INTO enc_vacancies(id,company_id,funcao,cidade,salario,req,guarantee,urgente,status,areas,obra_id,created_at) VALUES(?,?,?,?,?,?,0,0,\'aberta\',?,?,?)', [$id, $co['id'], $funcao, str($in, 'cidade', 120), $sal, str($in, 'req', 500), jenc(tagList($in['areas'] ?? [])), $obra ?: null, now()]);
            [$xs, $xv] = vagaExtras($in, false); $xv[] = $id; q('UPDATE enc_vacancies SET ' . implode(',', $xs) . ' WHERE id=?', $xv);
            enqueueEvent('vaga.publicada', ['vacancy_id' => $id]); bump(); out(['id' => $id]);
        }
        case 'vacancy/batch': {
            needPost(); $u = requireUser(); $co = tx(fn() => ownCompany($u, str($in, 'companyId', 36)));
            $itens = is_array($in['itens'] ?? null) ? array_values($in['itens']) : [];
            if (!$itens) throw new ApiError('Inclua ao menos uma função.');
            if (count($itens) > 30) throw new ApiError('Máximo de 30 funções por lote.');
            $linhas = []; $vistos = [];
            foreach ($itens as $i => $it) {
                $it = is_array($it) ? $it : []; $f = str($it, 'funcao', 120); $qt = (int)($it['qtd'] ?? 0); $sal = (float)($it['salario'] ?? 0); $n = $i + 1;
                if (!$f || $qt < 1 || $sal <= 0) throw new ApiError("Linha $n: informe função, quantidade e salário.");
                if ($qt > 500) throw new ApiError("Linha $n: máximo de 500 vagas por função.");
                $k = normFn($f); if (isset($vistos[$k])) throw new ApiError("Função repetida no lote: $f"); $vistos[$k] = 1;
                $linhas[] = [$f, $qt, $sal];
            }
            $obra = str($in, 'obraId', 36); if ($obra && !one('SELECT 1 x FROM enc_obras WHERE id=? AND company_id=?', [$obra, $co['id']])) $obra = '';
            $comum = is_array($in['comum'] ?? null) ? $in['comum'] : [];
            $cidade = str($in, 'cidade', 120); $req = str($in, 'req', 500); $areas = jenc(tagList($in['areas'] ?? []));
            $ids = tx(function () use ($linhas, $co, $obra, $comum, $cidade, $req, $areas) {
                $ids = [];
                foreach ($linhas as [$f, $qt, $sal]) {
                    $id = uuid();
                    q('INSERT INTO enc_vacancies(id,company_id,funcao,cidade,salario,req,guarantee,urgente,status,areas,obra_id,created_at) VALUES(?,?,?,?,?,?,0,0,\'aberta\',?,?,?)', [$id, $co['id'], $f, $cidade, $sal, $req, $areas, $obra ?: null, now()]);
                    [$xs, $xv] = vagaExtras(array_merge($comum, ['qtd' => $qt]), false); $xv[] = $id; q('UPDATE enc_vacancies SET ' . implode(',', $xs) . ' WHERE id=?', $xv);
                    $ids[] = $id;
                }
                return $ids;
            });
            foreach ($ids as $i => $id) enqueueEvent('vaga.publicada', ['vacancy_id' => $id, 'lote' => $ids, 'pos' => $i]);
            bump(); out(['ids' => $ids, 'vagas' => array_sum(array_column($linhas, 1))]);
        }
        case 'proposal/send': {
            needPost(); $u = requireUser(); $v = ownVacancy($u, str($in, 'vacancyId', 36)); $wid = str($in, 'workerId', 36);
            if ($v['status'] !== 'aberta') throw new ApiError('Vaga fechada.');
            if (!one('SELECT 1 x FROM enc_interests WHERE type=\'contact\' AND worker_id=? AND vacancy_id=?', [$wid, $v['id']])) throw new ApiError('PAGAMENTO_OBRIGATORIO');
            if (one('SELECT 1 x FROM enc_interests WHERE type=\'hired\' AND worker_id=? AND vacancy_id=?', [$wid, $v['id']])) throw new ApiError('Profissional já contratado nesta vaga.');
            $sal = (float)($in['salario'] ?? 0); if ($sal <= 0) $sal = (float)$v['salario'];
            $id = tx(function () use ($v, $wid, $sal, $in) {
                if (one("SELECT 1 x FROM enc_proposals WHERE vacancy_id=? AND worker_id=? AND status='enviada'" . forUpdate(), [$v['id'], $wid])) throw new ApiError('Já existe proposta aguardando resposta.', 409);
                $id = uuid();
                q('INSERT INTO enc_proposals(id,company_id,vacancy_id,worker_id,salario,inicio,mensagem,status,created_at) VALUES(?,?,?,?,?,?,?,\'enviada\',?)', [$id, $v['company_id'], $v['id'], $wid, $sal, ymd($in['inicio'] ?? ''), str($in, 'mensagem', 1000) ?: null, now()]);
                return $id;
            });
            enqueueEvent('proposta.enviada', ['proposal_id' => $id]); bump(); out(['id' => $id]);
        }
        case 'proposal/respond': {
            needPost(); $u = requireUser(); $id = str($in, 'id', 36); $aceitar = !empty($in['aceitar']);
            $ev = tx(function () use ($u, $id, $aceitar, $in) {
                $pr = one('SELECT * FROM enc_proposals WHERE id=?' . forUpdate(), [$id]); if (!$pr) throw new ApiError('Proposta não encontrada.', 404);
                if (!in_array($pr['worker_id'], myWorkerIds($u), true)) throw new ApiError('NAO_AUTORIZADO', 403);
                if ($pr['status'] !== 'enviada') throw new ApiError('Proposta já respondida.', 409);
                if ($aceitar) {
                    $v = one('SELECT status FROM enc_vacancies WHERE id=?' . forUpdate(), [$pr['vacancy_id']]);
                    if (!$v || $v['status'] !== 'aberta') { q("UPDATE enc_proposals SET status='expirada', respondida_em=? WHERE id=?", [now(), $id]); throw new ApiError('Esta vaga já foi fechada.', 409); }
                    q("UPDATE enc_proposals SET status='aceita', respondida_em=? WHERE id=?", [now(), $id]);
                    registrarContratacao($pr['worker_id'], $pr['vacancy_id']);
                    return 'proposta.aceita';
                }
                q("UPDATE enc_proposals SET status='recusada', motivo=?, respondida_em=? WHERE id=?", [str($in, 'motivo', 200) ?: null, now(), $id]);
                return 'proposta.recusada';
            });
            enqueueEvent($ev, ['proposal_id' => $id]); bump(); out(['ok' => true]);
        }
        case 'proposal/cancel': {
            needPost(); $u = requireUser(); $pr = one('SELECT * FROM enc_proposals WHERE id=?', [str($in, 'id', 36)]); if (!$pr) throw new ApiError('Proposta não encontrada.', 404);
            ownCompany($u, $pr['company_id']); if ($pr['status'] !== 'enviada') throw new ApiError('Proposta já respondida.', 409);
            q("UPDATE enc_proposals SET status='cancelada', respondida_em=? WHERE id=? AND status='enviada'", [now(), $pr['id']]); bump(); out(['ok' => true]);
        }
        case 'vacancy/update': {
            needPost(); $u = requireUser(); $v = ownVacancy($u, str($in, 'id', 36)); $p = $in['patch'] ?? [];
            if ((isset($p['guarantee']) && (int)$p['guarantee'] === 1 && !(int)$v['guarantee']) || (isset($p['urgente']) && (int)$p['urgente'] === 1 && !(int)$v['urgente']))
                throw new ApiError('PAGAMENTO_OBRIGATORIO');
            $set = []; $vals = [];
            foreach (['funcao' => 120, 'cidade' => 120, 'req' => 500] as $k => $max) if (array_key_exists($k, $p)) { $set[] = "$k=?"; $vals[] = mb_substr(trim((string)$p[$k]), 0, $max); }
            if (array_key_exists('salario', $p)) { $set[] = 'salario=?'; $vals[] = max(0, (float)$p['salario']); }
            if (array_key_exists('areas', $p)) { $set[] = 'areas=?'; $vals[] = jenc(tagList($p['areas'])); }
            [$xs, $xv] = vagaExtras($p, true); $set = array_merge($set, $xs); $vals = array_merge($vals, $xv);
            $novoSt = array_key_exists('status', $p) ? (in_array($p['status'], ['preenchida', 'cancelada'], true) ? $p['status'] : 'aberta') : null;
            if ($novoSt === 'cancelada' && $v['status'] !== 'aberta') throw new ApiError('Só vagas abertas podem ser canceladas.');
            foreach (['guarantee', 'urgente'] as $k) if (array_key_exists($k, $p) && (int)$p[$k] === 0) { $set[] = "$k=0"; }
            if ($set) { $vals[] = $v['id']; q('UPDATE enc_vacancies SET ' . implode(',', $set) . ' WHERE id=?', $vals); }
            if ($novoSt !== null && $novoSt !== $v['status']) {
                if ($novoSt === 'aberta') q('UPDATE enc_vacancies SET status=\'aberta\', fechada_em=NULL, motivo_cancel=NULL WHERE id=?', [$v['id']]);
                else fecharVaga($v['id'], $novoSt, $novoSt === 'cancelada' ? (str($p, 'motivoCancel', 200) ?: null) : null);
                if ($novoSt === 'cancelada') audit('vaga.cancelada', ['vaga' => $v['id'], 'funcao' => $v['funcao'], 'motivo' => str($p, 'motivoCancel', 200)], $u);
            }
            if ($set || $novoSt !== null) bump();
            out(['ok' => true]);
        }
        case 'vacancy/delete': {
            needPost(); $u = requireUser(); $v = ownVacancy($u, str($in, 'id', 36));
            tx(function () use ($v) { q('DELETE FROM enc_interests WHERE vacancy_id=?', [$v['id']]); q('DELETE FROM enc_vacancies WHERE id=?', [$v['id']]); });
            bump(); out(['ok' => true]);
        }
        case 'interest/add': {
            needPost(); $u = requireUser(); $type = str($in, 'type', 20); $wid = str($in, 'workerId', 36); $vid = str($in, 'vacancyId', 36);
            if ($type === 'interest' || $type === 'company_interest') {
                if ($type === 'interest') {
                    if (!in_array($wid, myWorkerIds($u), true)) throw new ApiError('NAO_AUTORIZADO', 403);
                } else ownVacancy($u, $vid);
                $v0 = one('SELECT company_id FROM enc_vacancies WHERE id=?',[$vid]);
                if (!$v0) throw new ApiError('Vaga indisponível.');
                $result = tx(function () use ($type, $wid, $vid, $u, $v0) {
                    // Same lock order as paid unlocks, including other vacancies of this company.
                    if (!one('SELECT id FROM enc_companies WHERE id=?'.forUpdate(),[$v0['company_id']])) throw new ApiError('Vaga indisponível.');
                    // Serializa as confirmações simultâneas para que a segunda sempre reconheça o match.
                    $v = one('SELECT id,status,company_id FROM enc_vacancies WHERE id=?' . forUpdate(), [$vid]);
                    if (!$v || $v['company_id'] !== $v0['company_id'] || $v['status'] !== 'aberta') throw new ApiError('Vaga indisponível.');
                    if (!one('SELECT id FROM enc_workers WHERE id=?', [$wid])) throw new ApiError('Candidato inválido.');
                    $n = q(insertIgnore() . ' INTO enc_interests(type,worker_id,vacancy_id,created_at) VALUES(?,?,?,?)', [$type, $wid, $vid, now()])->rowCount();
                    $match = releaseMutualMatch($vid, $wid);
                    if ($match['released']) audit('match.confirmado', ['vacancy_id' => $vid, 'worker_id' => $wid, 'liberacao' => 'interesse_mutuo'], $u);
                    return $match + ['created' => $n > 0];
                });
                if ($type === 'interest' && $result['created']) enqueueEvent('candidatura.criada', ['vacancy_id' => $vid, 'worker_id' => $wid]);
                if ($result['released']) enqueueEvent('contato.liberado', ['vacancy_id' => $vid, 'worker_id' => $wid]);
                bump(); out(['ok' => true, 'matched' => $result['matched'], 'contactReleased' => $result['released']]);
            } elseif ($type === 'hired' || $type === 'noshow') {
                ownVacancy($u, $vid);
                if (!one('SELECT 1 x FROM enc_interests WHERE type=\'contact\' AND worker_id=? AND vacancy_id=?', [$wid, $vid])) throw new ApiError('PAGAMENTO_OBRIGATORIO');
                $n = tx(function () use ($type, $wid, $vid) {
                    if ($type === 'hired') return registrarContratacao($wid, $vid);
                    return q(insertIgnore() . ' INTO enc_interests(type,worker_id,vacancy_id,created_at) VALUES(?,?,?,?)', [$type, $wid, $vid, now()])->rowCount();
                });
                if ($n) enqueueEvent($type === 'hired' ? 'contratacao.realizada' : 'noshow.registrado', ['vacancy_id' => $vid, 'worker_id' => $wid]);
            } else throw new ApiError('Confirme o interesse mútuo ou use o desbloqueio de contato.');
            bump(); out(['ok' => true]);
        }
        case 'interest/remove': {
            needPost(); $u = requireUser(); $wid = str($in, 'workerId', 36);
            if (str($in, 'type', 20) !== 'interest' || !in_array($wid, myWorkerIds($u), true)) throw new ApiError('NAO_AUTORIZADO', 403);
            $vid = str($in, 'vacancyId', 36);
            tx(function () use ($wid, $vid) {
                one('SELECT id FROM enc_vacancies WHERE id=?' . forUpdate(), [$vid]);
                q('DELETE FROM enc_interests WHERE type=\'interest\' AND worker_id=? AND vacancy_id=?', [$wid, $vid]);
            });
            bump(); out(['ok' => true]);
        }
        case 'favorite/toggle': {
            needPost(); $u = requireUser(); $cid = str($in, 'companyId', 36); tx(fn() => ownCompany($u, $cid)); $wid = str($in, 'workerId', 36);
            if (!empty($in['on'])) q(insertIgnore() . ' INTO enc_favorites(company_id,worker_id) VALUES(?,?)', [$cid, $wid]);
            else q('DELETE FROM enc_favorites WHERE company_id=? AND worker_id=?', [$cid, $wid]);
            bump(); out(['ok' => true]);
        }
        case 'rate/worker': {   // empresa avalia profissional que ela desbloqueou nesta vaga — visível só para empresas
            needPost(); $u = requireUser(); $cid = str($in, 'companyId', 36); $wid = str($in, 'workerId', 36); $vid = str($in, 'vacancyId', 36); $st = (int)($in['stars'] ?? 0);
            if ($st < 1 || $st > 5) throw new ApiError('Nota inválida.');
            tx(function () use ($u, $cid, $wid, $vid, $st, $in) {
                ownCompany($u, $cid); $v = one('SELECT company_id FROM enc_vacancies WHERE id=?', [$vid]);
                if (!$v || $v['company_id'] !== $cid || !one('SELECT 1 x FROM enc_interests WHERE type=\'contact\' AND worker_id=? AND vacancy_id=?', [$wid, $vid])) throw new ApiError('NAO_AUTORIZADO', 403);
                if (one('SELECT 1 x FROM enc_reviews WHERE alvo_tipo=\'worker\' AND alvo_id=? AND autor_id=? AND vacancy_id=?', [$wid, $cid, $vid])) throw new ApiError('Você já avaliou este profissional nesta vaga.');
                q('INSERT INTO enc_reviews(alvo_tipo,alvo_id,autor_tipo,autor_id,vacancy_id,nota,tags,comentario,created_at) VALUES(\'worker\',?,\'company\',?,?,?,?,?,?)', [$wid, $cid, $vid, $st, jenc(tagList($in['tags'] ?? [], 8, 40)), str($in, 'comentario', 600), now()]);
                $w = one('SELECT rating,n_aval FROM enc_workers WHERE id=?' . forUpdate(), [$wid]); $n = (int)$w['n_aval'] + 1;
                q('UPDATE enc_workers SET rating=?, n_aval=?, concl=concl+1 WHERE id=?', [round(((float)$w['rating'] * (int)$w['n_aval'] + $st) / $n, 1), $n, $wid]);
            }); bump(); out(['ok' => true]);
        }
        case 'rate/company': {   // profissional avalia empresa que o desbloqueou — visível só para profissionais, autor anônimo
            needPost(); $u = requireUser(); $cid = str($in, 'companyId', 36); $vid = str($in, 'vacancyId', 36); $st = (int)($in['stars'] ?? 0);
            if ($st < 1 || $st > 5) throw new ApiError('Nota inválida.');
            $wid = null; foreach (myWorkerIds($u) as $w) if (one('SELECT 1 x FROM enc_interests i JOIN enc_vacancies v ON v.id=i.vacancy_id WHERE i.type=\'contact\' AND i.worker_id=? AND i.vacancy_id=? AND v.company_id=?', [$w, $vid, $cid])) $wid = $w;
            if (!$wid) throw new ApiError('NAO_AUTORIZADO', 403);
            tx(function () use ($cid, $wid, $vid, $st, $in) {
                if (one('SELECT 1 x FROM enc_reviews WHERE alvo_tipo=\'company\' AND alvo_id=? AND autor_id=? AND vacancy_id=?', [$cid, $wid, $vid])) throw new ApiError('Você já avaliou esta empresa nesta vaga.');
                q('INSERT INTO enc_reviews(alvo_tipo,alvo_id,autor_tipo,autor_id,vacancy_id,nota,tags,comentario,created_at) VALUES(\'company\',?,\'worker\',?,?,?,?,?,?)', [$cid, $wid, $vid, $st, jenc(tagList($in['tags'] ?? [], 8, 40)), str($in, 'comentario', 600), now()]);
                $c = one('SELECT rating,n_aval FROM enc_companies WHERE id=?' . forUpdate(), [$cid]); $n = (int)$c['n_aval'] + 1;
                q('UPDATE enc_companies SET rating=?, n_aval=? WHERE id=?', [round(((float)$c['rating'] * (int)$c['n_aval'] + $st) / $n, 1), $n, $cid]);
            }); bump(); out(['ok' => true]);
        }
        case 'billing/worker/consume': { needPost(); $u=requireUser(); out(consumeWorkerCredits($u,str($in,'workerId',36),str($in,'vacancyId',36),(int)($in['expectedCost'] ?? -1))); }
        case 'billing/worker/order': { needPost(); $u=requireUser(); out(['code'=>createWorkerPackage($u,str($in,'workerId',36),str($in,'item',60))]); }
        case 'admin/worker/grant': { needPost(); $a=requireAdmin(); $delta=filter_var($in['delta']??null,FILTER_VALIDATE_INT); if ($delta===false) throw new ApiError('Quantidade deve ser inteira.'); grantWorkerCredits($a,str($in,'workerId',36),$delta,str($in,'motivo',200)); out(['ok'=>true]); }
        case 'billing/consume': { needPost(); $u = requireUser(); out(consume($u, str($in, 'companyId', 36), str($in, 'service', 20), ['vacancyId' => str($in['ref'] ?? [], 'vacancyId', 36), 'workerId' => str($in['ref'] ?? [], 'workerId', 36)], str($in, 'metodo', 20))); }
        case 'billing/order': { needPost(); $u = requireUser(); out(['code' => createOrder($u, str($in, 'companyId', 36), str($in, 'tipo', 20), str($in, 'item', 60), ['vacancyId' => str($in['ref'] ?? [], 'vacancyId', 36), 'workerId' => str($in['ref'] ?? [], 'workerId', 36)])]); }
        case 'billing/checkout': { needPost(); $u = requireUser(); out(mpCheckout($u, str($in, 'code', 12), str($in, 'returnUrl', 500))); }
        case 'mp/webhook': { needPost(); out(mpWebhook()); }

        case 'msg/send': {
            needPost(); $u = requireUser(); $vid = str($in, 'vacancyId', 36); $wid = str($in, 'workerId', 36); $body = str($in, 'body', 1000);
            if ($body === '') throw new ApiError('Mensagem vazia.');
            $v = one('SELECT * FROM enc_vacancies WHERE id=?', [$vid]); if (!$v) throw new ApiError('Vaga não encontrada.', 404);
            if (in_array($v['company_id'], myCompanyIds($u), true)) $from = 'empresa';
            elseif (in_array($wid, myWorkerIds($u), true)) $from = 'trabalhador';
            else throw new ApiError('NAO_AUTORIZADO', 403);
            if (!one('SELECT 1 x FROM enc_interests WHERE type=\'contact\' AND worker_id=? AND vacancy_id=?', [$wid, $vid])) throw new ApiError('PAGAMENTO_OBRIGATORIO');
            $last = one('SELECT COUNT(*) n FROM enc_messages WHERE vacancy_id=? AND worker_id=? AND from_role=? AND created_at>?', [$vid, $wid, $from, gmdate('Y-m-d H:i:s', time() - 60)]);
            if ((int)$last['n'] >= 20) throw new ApiError('Muitas mensagens em pouco tempo.', 429);
            $id = uuid(); q('INSERT INTO enc_messages(id,company_id,worker_id,vacancy_id,from_role,body,created_at) VALUES(?,?,?,?,?,?,?)', [$id, $v['company_id'], $wid, $vid, $from, $body, now()]);
            enqueueEvent('mensagem.enviada', ['message_id' => $id]); bump(); out(['id' => $id]);
        }
        case 'push/subscribe': {
            needPost(); $u = requireUser(); $ep = str($in, 'endpoint', 700); $k1 = str($in, 'p256dh', 200); $k2 = str($in, 'auth', 100);
            if (!preg_match('#^https://#', $ep) || !$k1 || !$k2) throw new ApiError('Assinatura inválida.');
            $h = hash('sha256', $ep);
            tx(function () use ($u, $ep, $h, $k1, $k2) { q('DELETE FROM enc_push_subscriptions WHERE endpoint_hash=?', [$h]);
                q('INSERT INTO enc_push_subscriptions(user_id,endpoint,endpoint_hash,p256dh,auth,created_at) VALUES(?,?,?,?,?,?)', [$u['id'], $ep, $h, $k1, $k2, now()]); });
            out(['ok' => true]);
        }

        /* ---------- Superadmin ---------- */
        case 'admin/settings': {
            needPost(); $a = requireAdmin(); $k = str($in, 'key', 20); $v = $in['value'] ?? null;
            if (!in_array($k, ['billing', 'notif'], true) || !is_array($v)) throw new ApiError('Configuração inválida.');
            $v = deepMerge(defaults()[$k], $v);
            if ($k === 'billing') { $v['servicos']['contato']['gratis'] = false; /* cobrança liga/desliga só pela chave própria */ $v['cobranca'] = cobrancaAtiva(); if ($e = validateBilling($v)) throw new ApiError($e); }
            if ($k === 'notif') unset($v['vapid']);
            saveSetting($k, $v, $a['id']); audit('config.' . $k, ['alteracoes' => array_slice((array)($in['changes'] ?? []), 0, 60)], $a); bump(); out(['ok' => true]);
        }
        case 'admin/cobranca': { needPost(); $a = requireAdmin(); if (!isset($in['ativa']) || !is_bool($in['ativa'])) throw new ApiError('Informe ativa: true/false.');
            setCobranca($a, $in['ativa'], str($in, 'motivo', 200)); out(['ok' => true, 'cobranca' => $in['ativa']]); }
        case 'admin/grant': { needPost(); $a = requireAdmin(); grantCredits($a, str($in, 'companyId', 36), (int)($in['delta'] ?? 0), str($in, 'motivo', 200)); out(['ok' => true]); }
        case 'admin/plan': { needPost(); $a = requireAdmin(); setPlan($a, str($in, 'companyId', 36), str($in, 'plan', 40) ?: null, str($in, 'motivo', 200)); out(['ok' => true]); }
        case 'admin/confirm': { needPost(); $a = requireAdmin(); $code = str($in, 'code', 12);
            $o = one('SELECT status FROM enc_payment_orders WHERE code=?', [$code]); if ($o && $o['status'] === 'confirmado') throw new ApiError('PEDIDO_JA_PROCESSADO', 409);
            out(fulfillOrder($code, $a, $a['email'], 'manual')); }
        case 'admin/cancel': { needPost(); $a = requireAdmin(); cancelOrder($a, str($in, 'code', 12), str($in, 'motivo', 200)); out(['ok' => true]); }
        case 'admin/webhook/add': {
            needPost(); $a = requireAdmin(); $url = str($in, 'url', 500); $ev = array_values(array_filter((array)($in['eventos'] ?? []), 'is_string'));
            if (!preg_match('#^https://[^\s]+$#', $url) || !$ev) throw new ApiError('URL https e ao menos um evento.');
            q('INSERT INTO enc_webhook_endpoints(id,url,eventos,secret,ativo,created_at) VALUES(?,?,?,?,1,?)', [uuid(), $url, jenc($ev), bin2hex(random_bytes(24)), now()]);
            audit('webhook.criado', ['url' => $url], $a); bump(); out(['ok' => true]);
        }
        case 'admin/webhook/update': { needPost(); requireAdmin(); q('UPDATE enc_webhook_endpoints SET ativo=? WHERE id=?', [!empty($in['ativo']) ? 1 : 0, str($in, 'id', 36)]); bump(); out(['ok' => true]); }
        case 'admin/webhook/delete': { needPost(); $a = requireAdmin(); q('DELETE FROM enc_webhook_endpoints WHERE id=?', [str($in, 'id', 36)]); audit('webhook.removido', ['id' => str($in, 'id', 36)], $a); bump(); out(['ok' => true]); }
        case 'admin/webhook/test': { needPost(); requireAdmin(); $ep = one('SELECT * FROM enc_webhook_endpoints WHERE id=?', [str($in, 'id', 36)]); if (!$ep) throw new ApiError('Webhook não encontrado.', 404);
            out(deliverWebhook($ep, 'teste', ['mensagem' => 'Teste de entrega'])); }
        case 'admin/health': { requireAdmin(); $w = cfg('whatsapp', []);
            out(['mercadopago' => (bool)cfg('mercadopago.access_token'), 'mercadopago_webhook' => (bool)cfg('mercadopago.webhook_secret'), 'push' => (bool)cfg('vapid.private_pem'),
                'whatsapp' => !empty($w['provider']) ? $w['provider'] : false, 'email' => (bool)cfg('email.resend_key'), 'fila' => (int)(one('SELECT COUNT(*) n FROM enc_jobs WHERE status=\'pendente\'')['n'] ?? 0)]); }
        case 'admin/system': {
            requireAdmin(); $pdo = db();
            $sv = one("SELECT v FROM enc_meta WHERE k='schema'")['v'] ?? null;
            $cont = []; foreach (['enc_users' => 'usuarios', 'enc_companies' => 'empresas', 'enc_workers' => 'profissionais', 'enc_vacancies' => 'vagas', 'enc_payment_orders' => 'pedidos'] as $t => $k) $cont[$k] = (int)one("SELECT COUNT(*) n FROM $t")['n'];
            out(['app' => APP_VERSION, 'schema' => $sv, 'schemaEsperado' => SCHEMA_VERSION, 'pendentes' => pendingMigrations($pdo, __DIR__ . '/schema.sql'),
                 'banco' => isMysql() ? (string)$pdo->query('SELECT VERSION()')->fetchColumn() : 'SQLite', 'php' => PHP_VERSION, 'contagem' => $cont,
                 'migracoes' => array_map(fn($a) => ['at' => iso($a['at']), 'detalhe' => jdec($a['detail'])], all("SELECT at,detail FROM enc_audit_log WHERE action IN ('sistema.migrado','sistema.instalado','sistema.atualizado') ORDER BY id DESC LIMIT 10"))]);
        }
        case 'admin/migrate': {
            needPost(); $a = requireAdmin(); [$n, $added] = runMigrations(db(), __DIR__ . '/schema.sql');
            audit('sistema.migrado', ['versao' => SCHEMA_VERSION, 'colunas' => $added, 'manual' => true], $a); bump(); out(['ok' => true, 'tabelas' => $n, 'adicionados' => $added]);
        }
        case 'admin/backup': {   // cópia completa em JSON (sem sessões e fila) — guardar em local seguro
            $a = requireAdmin(); $dump = ['encaixa' => APP_VERSION, 'schema' => one("SELECT v FROM enc_meta WHERE k='schema'")['v'] ?? null, 'gerado_em' => gmdate('c'), 'tabelas' => []];
            foreach (['enc_users', 'enc_companies', 'enc_workers', 'enc_vacancies', 'enc_interests', 'enc_favorites', 'enc_settings', 'enc_meta', 'enc_audit_log', 'enc_credit_ledger', 'enc_payment_orders', 'enc_payment_events',
                      'enc_messages', 'enc_webhook_endpoints', 'enc_webhook_deliveries', 'enc_push_subscriptions', 'enc_obras', 'enc_reviews'] as $t) $dump['tabelas'][$t] = all("SELECT * FROM $t");
            audit('sistema.backup', ['registros' => array_sum(array_map('count', $dump['tabelas']))], $a);
            header('Content-Disposition: attachment; filename="encaixa-backup-' . gmdate('Y-m-d-His') . '.json"');
            out($dump);
        }
        default: throw new ApiError('Rota não encontrada.', 404);
    }
} catch (ApiError $e) {
    out(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('encaixa: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
    out(['error' => $e->getMessage() === 'NAO_INSTALADO' ? 'NAO_INSTALADO' : 'Erro interno.'], 500);
}
