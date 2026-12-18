<?php
declare(strict_types=1);
require_once __DIR__.'/app/bootstrap.php';
if(is_file(__DIR__.'/app/Extensions.php'))require_once __DIR__.'/app/Extensions.php';
require_once __DIR__.'/app/Smtp.php';
require_once __DIR__.'/app/Notifications.php';
require_once __DIR__.'/app/ProjectCovers.php';
require_once __DIR__.'/app/UiPreferences.php';
require_once __DIR__.'/app/MeasurementBatch.php';   // 4.4.93: medição em lote
/** Perfil mínimo exigido por operação: financeiro e contratos exigem administrador; inspeções exigem medição. */
function required_permission(string $action,array $body):string {
    $collection=$body['collection']??'';
    if(in_array($action,['project_archive','project_restore'],true))return 'admin';
    if($action==='save_project'&&array_key_exists('status',$body))return 'admin';
    if($action==='project_cover_upload'||$action==='project_cover_remove')return 'plan';
    if($action==='measure'||$action==='measure_batch'||$action==='measurement_delete')return 'measure';
    if($action==='budget_category_save')return 'admin';
    if($action==='dashboard_refresh')return 'view';
    if(in_array($action,['upsert','remove'],true)&&in_array($collection,['costs','budget','budget_links','contracts','suppliers'],true))return 'admin';
    if(in_array($action,['upsert','remove'],true)&&$collection==='quality_inspections')return 'measure';
    if(in_array($action,['import_budget','budget_snapshot','import_costs','auto_link_budget','budget_bulk_weight','budget_link_set','contract_measure'],true))return 'admin';
    return 'plan';
}
function project_response(Store $s,array $p,array $u,?array $record=null):array {
    $permissions=$s->permission($u,$p);$public=$p;$public['planning_presets']=PlanningTemplates::presets();unset($public['history'],$public['_result_record'],$public['dashboard_stamp']);$h=$p['history']??['undo'=>[],'redo'=>[]];$public['history']=['undo'=>count($h['undo']??[]),'redo'=>count($h['redo']??[])];
    return ['project'=>$public,'metrics'=>Planning::metrics($p,null,false,$permissions['view_earned_value']),'permissions'=>$permissions,'csrf'=>csrf_token(),'record'=>$record];
}
/** Metadados de obras: paginação SQL real com autorização por empresa e vínculo. */
function paged_company_projects(Store $s,array $companies,int $offset):array {
    $terms=[];$params=[];
    foreach($companies as $c){
        $allowedIds=json_decode((string)($c['project_ids']??'[]'),true);
        $allowedIds=is_array($allowedIds)?array_values(array_filter($allowedIds,'is_string')):[];
        if(($c['role']??'admin')==='admin'){$terms[]='p.company_id=?';$params[]=$c['id'];}
        elseif($allowedIds){
            $terms[]='(p.company_id=? AND p.id IN ('.implode(',',array_fill(0,count($allowedIds),'?')).'))';
            $params[]=$c['id'];array_push($params,...$allowedIds);
        }
    }
    if(!$terms)return ['projects'=>[],'next_offset'=>$offset,'has_more'=>false];
    // LIMIT 11 permite verificar a existência da página seguinte sem COUNT pesado.
    $rows=$s->all('SELECT p.id,p.company_id,p.name,p.start_date,p.status,p.revision FROM projects p JOIN companies c ON c.id=p.company_id WHERE ('.implode(' OR ',$terms).') ORDER BY c.name,p.name,p.id LIMIT 11 OFFSET '.$offset,$params);
    $hasMore=count($rows)>10;
    $items=array_slice($rows,0,10);
    foreach($items as &$pr){$pr['revision']=(int)$pr['revision'];$pr['has_preview']=false;}unset($pr);
    return ['projects'=>$items,'next_offset'=>$offset+count($items),'has_more'=>$hasMore];
}
function paged_companies(Store $s,array $u):array {
    if(!empty($u['superadmin']))$companies=$s->all('SELECT * FROM companies ORDER BY name');
    else $companies=$s->all('SELECT c.*,m.role,m.project_ids FROM companies c JOIN memberships m ON m.company_id=c.id WHERE m.user_id=? ORDER BY c.name',[$u['id']]);
    return array_values(array_filter($companies,fn($c)=>!isset($u['_api_company'])||$u['_api_company']===$c['id']));
}
try {
    $action=$_GET['action']??'bootstrap';if(!is_string($action)||!preg_match('/^[a-z_]{1,64}$/D',$action))throw new RuntimeException('Ação inválida.',400);$method=$_SERVER['REQUEST_METHOD']??'GET';
    $body=[];if($method==='POST'){
        $length=(int)($_SERVER['CONTENT_LENGTH']??0);$max=str_contains($_SERVER['CONTENT_TYPE']??'','multipart/form-data')?11*1024*1024:4*1024*1024;if($length>$max)throw new RuntimeException('Requisição excede 4 MB.',413);
        if(str_contains($_SERVER['CONTENT_TYPE']??'','multipart/form-data'))$body=$_POST;
        else{$raw=file_get_contents('php://input');try{$body=$raw!==''?json_decode($raw,true,64,JSON_THROW_ON_ERROR):[];}catch(JsonException){throw new RuntimeException('JSON inválido.',400);}if(!is_array($body)||array_is_list($body)&&count($body))throw new RuntimeException('O corpo deve ser um objeto JSON.',400);}
    }elseif($method!=='GET')throw new RuntimeException('Método não permitido.',405);
    // Campos internos preenchidos pelo servidor nunca são aceitos do cliente.
    unset($body['_source'],$body['_apply']);
    $s=db();rate_limit($s,'api',240,60);
    if(class_exists('Extensions')){if(in_array($action,['recover','reset_password'],true)&&$method!=='POST')throw new RuntimeException('Use POST.',405);if($action==='recover')require_csrf($body);$extra=Extensions::dispatchPublic($action,$body,$s);if($extra!==null)json_response($extra);}
    if($action==='bootstrap'){
        $u=current_user(false);if(!$u)json_response(['user'=>null,'csrf'=>csrf_token(),'companies'=>[],'projects'=>[],'plans'=>Store::PLANS]);
        csrf_token();if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        $companies=paged_companies($s,$u);
        $page=paged_company_projects($s,$companies,0);
        foreach($companies as &$c){$c['role']=$c['role']??'admin';unset($c['project_ids']);}unset($c);
        json_response(['user'=>$u,'csrf'=>csrf_token(),'companies'=>$companies,'projects'=>$page['projects'],'projects_page'=>['next_offset'=>$page['next_offset'],'has_more'=>$page['has_more']],'plans'=>Store::PLANS]);
    }
    if($action==='login'){
        if($method!=='POST')throw new RuntimeException('Use POST.',405);require_csrf($body);rate_limit($s,'login',10,900);
        $email=strtolower(Domain::text($body['email']??'','e-mail',254));$password=(string)($body['password']??'');$u=$s->one('SELECT * FROM users WHERE email=? AND active=1',[$email]);
        $dummy='$2y$10$Fzl0JcqpsvIGSPnl8ZM5U.uMz09MIyuDDtttay31vyNRfkxbqbTVi';$valid=password_verify($password,$u['password_hash']??$dummy);if(!$u||!$valid)throw new RuntimeException('E-mail ou senha incorretos.',401);
        if(password_needs_rehash($u['password_hash'],PASSWORD_DEFAULT))$s->query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$u['id']]);session_regenerate_id(true);$_SESSION=['user_id'=>$u['id'],'csrf'=>bin2hex(random_bytes(32)),'last_active'=>time()];$s->audit($u,'login',null,null);json_response(['user'=>['id'=>$u['id'],'name'=>$u['name'],'email'=>$u['email'],'superadmin'=>(bool)$u['superadmin']],'csrf'=>csrf_token()]);
    }
    $u=current_user();if($method==='POST')require_csrf($body);
    // Leitura demorada não deve reter lock de sessão e bloquear outras abas/requisições.
    if($method==='GET'){csrf_token();if(session_status()===PHP_SESSION_ACTIVE)session_write_close();}
    if($result=UiPreferences::dispatch($action,$body,$s,$u))json_response($result);
    // 4.4.84 · Gestão de Custos (padrão Prevision): rotas cost_* em app/costs/CostApi.php.
    if(str_starts_with($action,'cost_')){require_once __DIR__.'/app/costs/CostApi.php';json_response((CostApi::dispatch($action,$body,$s,$u)??[])+['csrf'=>csrf_token()]);}
    if($action==='projects_page'){
        $offset=(string)($_GET['offset']??'');
        if(!preg_match('/^(0|[1-9][0-9]{0,6})$/D',$offset))throw new RuntimeException('Offset inválido.',400);
        $page=paged_company_projects($s,paged_companies($s,$u),(int)$offset);
        json_response($page+['csrf'=>csrf_token()]);
    }
    $readActions=['project','metrics','macro_preview','replan_preview','audit','members','api_tokens'];$publicReads=['project','metrics','audit','members','api_tokens','project_previews','portfolio_overview','analytics','notifications','notification_prefs','people','migration_005_preview'];
    if(!in_array($action,$publicReads,true)&&$method!=='POST')throw new RuntimeException('Use POST para esta operação.',405);
    // Consulta somente obras autorizadas: prévias e visão estratégica não expõem dados de outras empresas.
    $allowedProjects=function()use($s,$u):array{
        $allowed=[];
        if(!empty($u['superadmin'])){
            foreach($s->all('SELECT id,company_id FROM projects') as $pr)if(!isset($u['_api_company'])||$u['_api_company']===$pr['company_id'])$allowed[$pr['id']]=true;
        }else{
            foreach($s->all('SELECT company_id,role,project_ids FROM memberships WHERE user_id=?',[$u['id']]) as $member){
                if(isset($u['_api_company'])&&$u['_api_company']!==$member['company_id'])continue;
                if($member['role']==='admin')foreach($s->all('SELECT id FROM projects WHERE company_id=?',[$member['company_id']]) as $pr)$allowed[$pr['id']]=true;
                else foreach(json_decode($member['project_ids']??'[]',true)?:[] as $id)$allowed[$id]=true;
            }
        }
        return $allowed;
    };
    // Migração 005 pelo navegador (hospedagem sem CLI): prévia por GET, aplicação por POST; só superadministrador.
    if($action==='migration_005_preview'||$action==='migration_005_apply'){
        if(empty($u['superadmin']))throw new AccessException('Apenas o administrador do Gestrix pode rodar migrações.');
        require_once __DIR__.'/migrations/005_orcamento_principal.php';$over=is_array($body['principal']??null)?$body['principal']:[];$plan=Migration005::plan($s,$over);
        if($action==='migration_005_preview')json_response(['plan'=>$plan,'report'=>Migration005::report($plan),'csrf'=>csrf_token()]);
        json_response(['updated'=>Migration005::apply($s,$plan),'report'=>Migration005::report(Migration005::plan($s)),'csrf'=>csrf_token()]);
    }
    if($action==='portfolio_overview'){
        $company=Domain::text($_GET['company_id']??'','empresa',36);$rows=[];
        foreach(array_keys($allowedProjects()) as $pid){if(count($rows)>=200)break;try{$pr=$s->loadProject($pid);if(!$pr||$pr['company_id']!==$company)continue;$row=Features24::strategicRow($pr);}catch(Throwable $e){if(Store::busy($e))throw $e;error_log('Visão estratégica: obra '.$pid.' ignorada: '.$e->getMessage());if(!empty($pr['id'])&&($pr['company_id']??'')===$company)$rows[]=['id'=>$pr['id'],'name'=>$pr['name'],'status'=>$pr['status'],'section'=>'','typology'=>$pr['typology']??'','error'=>'Indicadores indisponíveis: '.$e->getMessage(),'milestones'=>[],'semaphore'=>'no_baseline'];continue;}$rows[]=$s->permission($u,$pr)['view_earned_value']?$row:EarnedValuePolicy::filter($row);}
        usort($rows,fn($a,$b)=>strcmp($a['section'].$a['name'],$b['section'].$b['name']));
        json_response(['projects'=>$rows,'csrf'=>csrf_token()]);
    }
    if($action==='project_previews'){
        // Máximo de 10 IDs autorizados por requisição para evitar sobrecarga no PHP compartilhado.
        $allowed=$allowedProjects();
        $ids=[];
        if(isset($_GET['ids'])){
            foreach(explode(',',(string)$_GET['ids']) as $id){
                $id=trim($id);if($id!==''&&isset($allowed[$id]))$ids[$id]=true;
            }
            if(count($ids)>10)throw new RuntimeException('Máximo de 10 obras por lote.',400);
        }else{
            $ids=array_slice($allowed,0,10,true);
        }
        $ids=array_keys($ids);
        $previews=[];$covers=[];$metas=[];
        foreach($ids as $id){$previews[$id]=['activities'=>0,'finished'=>0,'late'=>0,'progress'=>0,'start'=>'','end'=>'','_weight'=>0,'_weighted'=>0];$covers[$id]=false;}
        $cacheDir=__DIR__.'/storage/private/preview_cache';
        $cacheReady=is_dir($cacheDir)||(is_dir(dirname($cacheDir))&&@mkdir($cacheDir,0700,true));
        $cacheFiles=[];$pending=[];
        if($ids){
            $holders=implode(',',array_fill(0,count($ids),'?'));
            foreach($s->all("SELECT id,revision,payload FROM projects WHERE id IN ($holders)",$ids) as $meta){
                $id=$meta['id'];$value=json_decode($meta['payload'],true);
                $covers[$id]=!empty($value['preview_image']);
                $metas[$id]=['address'=>trim(implode(', ',array_filter([(string)($value['address']??''),(string)($value['city']??''),(string)($value['state']??'')]))),'typology'=>(string)($value['typology']??''),'area'=>0.0,'_area'=>(float)($value['area']??0),'team'=>[]];
                $path=$cacheDir.'/'.hash('sha256',$id).'.json';$cacheFiles[$id]=[$path,(int)$meta['revision']];
                $cache=$cacheReady&&is_file($path)?json_decode((string)@file_get_contents($path),true):null;
                if(is_array($cache)&&($cache['version']??null)===2&&($cache['revision']??null)===(int)$meta['revision']&&is_array($cache['stats']??null)){
                    $previews[$id]=$cache['stats'];
                }else{$pending[]=$id;}
            }
        }
        if($pending){
            $holders=implode(',',array_fill(0,count($pending),'?'));
            foreach($s->all("SELECT project_id,collection,payload FROM records WHERE project_id IN ($holders) AND collection IN ('activities','tasks','restrictions','incorporation')",$pending) as $record){
                $id=$record['project_id'];$r=json_decode($record['payload'],true);
                if(!is_array($r)||!isset($previews[$id]))continue;
                $collection=$record['collection'];
                $completed=$collection==='activities'?((float)($r['progress']??0)>=100):(($r['status']??'todo')==='done');
                if($collection==='activities'){
                    $weight=max(1,(float)($r['duration']??1));
                    $previews[$id]['_weight']+=$weight;
                    $previews[$id]['_weighted']+=$weight*max(0,min(100,(float)($r['progress']??0)));
                    $previews[$id]['activities']++;
                    // Período previsto da obra (home no padrão Prevision): menor início e maior fim das atividades.
                    $aStart=(string)($r['start']??'');$aEnd=(string)($r['end']??'');
                    if($aStart!==''&&($previews[$id]['start']===''||$aStart<$previews[$id]['start']))$previews[$id]['start']=$aStart;
                    if($aEnd!==''&&($previews[$id]['end']===''||$aEnd>$previews[$id]['end']))$previews[$id]['end']=$aEnd;
                }
                if($completed)$previews[$id]['finished']++;
                $due=match($collection){'activities','incorporation'=>$r['end']??'','restrictions'=>$r['due']??'','tasks'=>$r['due']??date('Y-m-d',strtotime(($r['week']??date('Y-m-d')).' +6 days')),default=>''};
                if(!$completed&&$due!==''&&$due<date('Y-m-d'))$previews[$id]['late']++;
            }
        }
        foreach($pending as $id){
            $v=&$previews[$id];
            $v['progress']=$v['_weight']>0?round($v['_weighted']/$v['_weight'],1):0;
            unset($v['_weight'],$v['_weighted']);unset($v);
            if($cacheReady&&isset($cacheFiles[$id])){
                [$path,$revision]=$cacheFiles[$id];
                $tmp=$path.'.'.bin2hex(random_bytes(4)).'.tmp';
                if(@file_put_contents($tmp,json_encode(['version'=>2,'revision'=>$revision,'stats'=>$previews[$id]],JSON_UNESCAPED_UNICODE),LOCK_EX)!==false){@chmod($tmp,0600);if(!@rename($tmp,$path))@unlink($tmp);}
            }
        }
        // Cartões da guia Projetos (como no Prevision): área (cadastro ou soma dos lotes), endereço e equipe da obra.
        if($ids){$holders=implode(',',array_fill(0,count($ids),'?'));
            foreach($s->all("SELECT project_id,payload FROM records WHERE project_id IN ($holders) AND collection='locations'",$ids) as $rec){$l=json_decode($rec['payload'],true);if(isset($metas[$rec['project_id']]))$metas[$rec['project_id']]['_lots']=($metas[$rec['project_id']]['_lots']??0)+(float)($l['area']??0);}
            $comp=[];foreach($s->all("SELECT id,company_id FROM projects WHERE id IN ($holders)",$ids) as $r)$comp[$r['id']]=$r['company_id'];
            $byCompany=[];foreach(array_unique(array_values($comp)) as $cid)$byCompany[$cid]=$s->all('SELECT u.name,m.role,m.project_ids FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.company_id=? ORDER BY u.name',[$cid]);
            foreach($metas as $id=>&$m){/* D09: área da obra (cadastro, como no Prevision); sem cadastro, soma dos lotes */$m['area']=round((float)(($m['_area']??0)>0?$m['_area']:($m['_lots']??0)),2);$m['area_source']=($m['_area']??0)>0?'obra':'lotes';unset($m['_lots'],$m['_area']);
                foreach($byCompany[$comp[$id]??'']??[] as $row){$pids=json_decode((string)($row['project_ids']??'[]'),true)?:[];if(($row['role']??'')==='admin'||in_array($id,$pids,true))$m['team'][]=(string)$row['name'];}
                $m['team']=array_slice(array_values(array_unique($m['team'])),0,12);}
            unset($m);}
        json_response(['previews'=>$previews,'covers'=>$covers,'meta'=>$metas,'csrf'=>csrf_token()]);
    }
    if($action==='logout'){$_SESSION=[];session_regenerate_id(true);json_response(['ok'=>true,'csrf'=>csrf_token()]);}
    if(class_exists('Extensions')){$extra=Extensions::dispatch($action,$body,$s,$u);if($extra!==null)json_response($extra);}
    $notice=Notifications::dispatch($action,$body,$s,$u);if($notice!==null)json_response($notice);
    if($action==='company'){
        if(!empty($body['company_id'])){$cid=Domain::text($body['company_id'],'empresa',36);$s->requireAdmin($u,$cid);$old=$s->one('SELECT * FROM companies WHERE id=?',[$cid]);if(!$old)throw new RuntimeException('Empresa não encontrada.',404);$name=Domain::text($body['name']??'','nome');$s->transaction(function($s)use($cid,$name,$old,$u){$s->query('UPDATE companies SET name=? WHERE id=?',[$name,$cid]);$s->audit($u,'company_update',$cid,null,['before'=>['name'=>$old['name']],'after'=>['name'=>$name]]);});json_response(['company'=>array_merge($old,['name'=>$name])]);}if(!$u['superadmin'])throw new AccessException('Apenas o superadministrador pode cadastrar empresas.');$id=Domain::uuid();$name=Domain::text($body['name']??'','nome');$s->transaction(function($s)use($id,$name,$u){$s->query('INSERT INTO companies (id,name,plan,created_at) VALUES (?,?,?,?)',[$id,$name,'starter',gmdate('Y-m-d H:i:s')]);$s->query('INSERT INTO memberships (id,company_id,user_id,role,project_ids) VALUES (?,?,?,?,?)',[Domain::uuid(),$id,$u['id'],'admin','[]']);$s->audit($u,'company',$id,null,['name'=>$name]);});json_response(['company'=>['id'=>$id,'name'=>$name,'plan'=>'starter']]);
    }
    if($action==='plan'){
        if(!$u['superadmin'])throw new AccessException('Somente o superadministrador altera planos.');$company=Domain::text($body['company_id']??'','empresa',36);$plan=Domain::enum($body['plan']??'',array_keys(Store::PLANS),'plano');if(!$s->one('SELECT id FROM companies WHERE id=?',[$company]))throw new RuntimeException('Empresa não encontrada.',404);
        $s->transaction(function($s)use($company,$plan,$u){$limits=Store::PLANS[$plan];$count=(int)$s->one('SELECT COUNT(*) AS n FROM projects WHERE company_id=?',[$company])['n'];$users=(int)$s->one('SELECT COUNT(*) AS n FROM memberships WHERE company_id=?',[$company])['n'];if($count>$limits['projects']||$users>$limits['users'])throw new DomainException('O uso atual excede os limites do plano escolhido.');$s->query('UPDATE companies SET plan=? WHERE id=?',[$plan,$company]);$s->audit($u,'plan',$company,null,['plan'=>$plan]);});json_response(['ok'=>true,'plan'=>$plan]);
    }
    if(in_array($action,['member','members'],true)){
        $company=Domain::text($body['company_id']??$_GET['company_id']??'','empresa',36);$s->requireAdmin($u,$company);
        if($action==='members')json_response(['members'=>$s->all('SELECT u.id,u.name,u.email,m.role,m.project_ids FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.company_id=? ORDER BY u.name',[$company])]);
        $email=strtolower(Domain::text($body['email']??'','e-mail',254));if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('E-mail inválido.');$role=Domain::enum($body['role']??'', ['admin','planner','planner_measure','measure','viewer'],'perfil');$ids=$body['project_ids']??[];if(!is_array($ids)||count($ids)>500)throw new DomainException('Lista de obras inválida.');foreach($ids as $id){$p=$s->one('SELECT company_id FROM projects WHERE id=?',[$id]);if(!$p||$p['company_id']!==$company)throw new DomainException('Obra de outro escopo.');}if($role!=='admin'&&!count($ids))throw new DomainException('Vincule o colaborador a pelo menos uma obra.');
        $result=$s->transaction(function($s)use($body,$email,$company,$role,$ids,$u){$co=$s->one('SELECT * FROM companies WHERE id=?'.(!$s->sqlite()?' FOR UPDATE':''),[$company]);if(!$co)throw new DomainException('Empresa não encontrada.');$target=$s->one('SELECT * FROM users WHERE email=?',[$email]);$member=$target?$s->one('SELECT * FROM memberships WHERE company_id=? AND user_id=?',[$company,$target['id']]):null;
            if(!$member){$n=(int)$s->one('SELECT COUNT(*) AS n FROM memberships WHERE company_id=?',[$company])['n'];if($n>=Store::PLANS[$co['plan']]['users'])throw new DomainException('Limite de usuários do plano atingido.');}
            if(!$target){$name=Domain::text($body['name']??'','nome');$password=Domain::text($body['password']??'','senha',128);if(strlen($password)<10)throw new DomainException('A senha deve ter pelo menos 10 caracteres.');$target=['id'=>Domain::uuid(),'name'=>$name,'email'=>$email];$s->query('INSERT INTO users (id,name,email,password_hash,superadmin,active,created_at) VALUES (?,?,?,?,?,?,?)',[$target['id'],$name,$email,password_hash($password,PASSWORD_DEFAULT),0,1,gmdate('Y-m-d H:i:s')]);}
            elseif(!$member&&!$u['superadmin'])throw new AccessException('Convide o usuário existente para esta empresa em vez de alterar seu acesso diretamente.');
            if($member){if($member['role']==='admin'&&$role!=='admin'){$admins=(int)$s->one("SELECT COUNT(*) AS n FROM memberships WHERE company_id=? AND role='admin'",[$company])['n'];if($admins<=1)throw new DomainException('A empresa precisa manter um administrador.');}$s->query('UPDATE memberships SET role=?,project_ids=? WHERE id=?',[$role,json_encode(array_values(array_unique($ids))),$member['id']]);}else$s->query('INSERT INTO memberships (id,company_id,user_id,role,project_ids) VALUES (?,?,?,?,?)',[Domain::uuid(),$company,$target['id'],$role,json_encode(array_values(array_unique($ids)))]);
            $s->audit($u,'member',$company,null,['user_id'=>$target['id'],'role'=>$role,'project_ids'=>$ids]);return ['id'=>$target['id'],'name'=>$target['name'],'email'=>$email,'role'=>$role,'project_ids'=>$ids];});json_response(['member'=>$result]);
    }
    if($action==='audit'){$company=Domain::text($_GET['company_id']??$body['company_id']??'','empresa',36);$s->requireAdmin($u,$company);/* 4.4.104: registros antigos têm payload de vários MB (coleções inteiras); a lista devolve só um marcador para eles. */json_response(['audit'=>$s->all("SELECT id,company_id,project_id,user_id,action,CASE WHEN LENGTH(payload)>65536 THEN '{\"_truncated\":true}' ELSE payload END AS payload,ip,created_at FROM audit WHERE company_id=? ORDER BY created_at DESC,id DESC LIMIT 300",[$company])]);}
    if(in_array($action,['api_token','api_tokens','api_token_revoke','api_token_update','api_token_regenerate'],true)){
        $company=Domain::text($body['company_id']??$_GET['company_id']??'','empresa',36);$s->requireAdmin($u,$company);
        if($action==='api_tokens'){$now=gmdate('Y-m-d H:i:s');$tokens=array_map(fn($t)=>$t+['status'=>$t['revoked_at']?'inactive':($t['expires_at']&&$t['expires_at']<$now?'expired':'active')],$s->all('SELECT id,name,scopes,expires_at,revoked_at,created_at FROM api_tokens WHERE company_id=? ORDER BY created_at DESC',[$company]));json_response(['tokens'=>$tokens]);}
        if($action==='api_token_revoke'){$s->query('UPDATE api_tokens SET revoked_at=? WHERE id=? AND company_id=?',[gmdate('Y-m-d H:i:s'),$body['id']??'',$company]);$s->audit($u,$action,$company,null,['id'=>$body['id']??'']);json_response(['ok'=>true]);}
        if($action==='api_token_update'){$tid=Domain::text($body['id']??'','token',36);if(!$s->one('SELECT id FROM api_tokens WHERE id=? AND company_id=?',[$tid,$company]))throw new RuntimeException('Token não encontrado.',404);if(isset($body['name']))$s->query('UPDATE api_tokens SET name=? WHERE id=? AND company_id=?',[Domain::text($body['name'],'nome'),$tid,$company]);if(array_key_exists('active',$body))$s->query('UPDATE api_tokens SET revoked_at=? WHERE id=? AND company_id=?',[!empty($body['active'])?null:gmdate('Y-m-d H:i:s'),$tid,$company]);$s->audit($u,$action,$company,null,['id'=>$tid,'active'=>$body['active']??null]);json_response(['ok'=>true]);}
        if($action==='api_token_regenerate'){$tid=Domain::text($body['id']??'','token',36);if(!$s->one('SELECT id FROM api_tokens WHERE id=? AND company_id=?',[$tid,$company]))throw new RuntimeException('Token não encontrado.',404);$secret=bin2hex(random_bytes(32));$s->query('UPDATE api_tokens SET token_hash=?,revoked_at=NULL WHERE id=? AND company_id=?',[hash('sha256',$secret),$tid,$company]);$s->audit($u,$action,$company,null,['id'=>$tid]);json_response(['token'=>$secret,'id'=>$tid]);}
        $scopes=$body['scopes']??['read'];if(!is_array($scopes)||array_diff($scopes,['read']))throw new DomainException('Esta versão permite tokens apenas de leitura.');$secret=bin2hex(random_bytes(32));$id=Domain::uuid();$name=Domain::text($body['name']??'','nome');$days=(int)($body['expires_days']??90);if(!in_array($days,[0,7,30,90,180,360],true))throw new DomainException('Validade inválida.');$expires=$days?(new DateTimeImmutable('+'.$days.' days'))->format('Y-m-d H:i:s'):null;$s->query('INSERT INTO api_tokens (id,company_id,user_id,name,token_hash,scopes,expires_at,created_at) VALUES (?,?,?,?,?,?,?,?)',[$id,$company,$u['id'],$name,hash('sha256',$secret),json_encode($scopes),$expires,gmdate('Y-m-d H:i:s')]);$s->audit($u,$action,$company,null,['id'=>$id]);json_response(['token'=>$secret,'id'=>$id,'expires_at'=>$expires]);
    }
    if($action==='create_project'){
        $company=Domain::text($body['company_id']??'','empresa',36);$s->requireAdmin($u,$company);$name=Domain::text($body['name']??'','nome');$start=Domain::date($body['start_date']??gmdate('Y-m-d'),'início');
        $p=$s->transaction(function($s)use($company,$name,$start,$body,$u){$co=$s->one('SELECT * FROM companies WHERE id=?'.(!$s->sqlite()?' FOR UPDATE':''),[$company]);if(!$co)throw new RuntimeException('Empresa não encontrada.',404);$n=(int)$s->one('SELECT COUNT(*) AS n FROM projects WHERE company_id=?',[$company])['n'];if($n>=Store::PLANS[$co['plan']]['projects'])throw new DomainException('Limite de obras do plano atingido.');$p=Domain::empty(Domain::uuid(),$company,$name,$start);if(!empty($body['template_id'])){$template=$s->loadProject((string)$body['template_id']);if(!$template)throw new DomainException('Modelo não encontrado.');$s->permission($u,$template);if($template['company_id']!==$company||$template['status']!=='template')throw new AccessException('Escolha um modelo desta empresa.');$p=Domain::cloneProject($template,$p['id'],$company,$name,$start);}elseif(!empty($body['copy_from_id'])){$source=$s->loadProject((string)$body['copy_from_id']);if(!$source||$source['company_id']!==$company)throw new AccessException('Escolha uma obra desta empresa para duplicar.');$s->permission($u,$source);$p=Domain::cloneProject($source,$p['id'],$company,$name,$start);}elseif(!empty($body['demo']))$p=Domain::demo($p);$s->insertProject($p);$p=$s->loadProject($p['id']);$s->audit($u,'create_project',$company,$p['id'],['demo'=>(bool)($body['demo']??false)]);return $p;});json_response(project_response($s,$p,$u));
    }
    $id=Domain::text($body['project_id']??$_GET['id']??'','obra',36);$p=$s->loadProject($id);if(!$p)throw new RuntimeException('Obra não encontrada.',404);$s->permission($u,$p);
    if($action==='project')json_response(project_response($s,$p,$u));
    if($action==='metrics'){$date=Domain::date($_GET['date']??gmdate('Y-m-d'),'data de referência');json_response(['metrics'=>Planning::metrics($p,$date,true,$s->permission($u,$p)['view_earned_value']),'permissions'=>$s->permission($u,$p),'csrf'=>csrf_token()]);}
    if($action==='analytics'){
        $kind=Domain::enum($_GET['kind']??'',['short_term','mid_term','productivity','histogram','contracts'],'painel');$date=Domain::date($_GET['date']??date('Y-m-d'),'data');$q=Features24::normalize($p);
        $data=match($kind){'short_term'=>Features24::shortTerm($q,$date,$s->permission($u,$p)['view_earned_value'],($_GET['view']??'')==='actual'?'actual':'planned'),'mid_term'=>Features24::midTerm($q,$date),'productivity'=>Features24::productivity($q,$date),'histogram'=>Features24::histogram($q,Domain::date($_GET['start']??$date,'início'),Domain::date($_GET['end']??Planning::days($date,90),'fim')),'contracts'=>['contracts'=>array_map(fn($k)=>Features24::contractStatus($q,$k),$q['contracts']),'rows'=>Features24::contractRows($q)]};
        json_response(['analytics'=>$data,'kind'=>$kind,'csrf'=>csrf_token()]);
    }
    $need=required_permission($action,$body);if($action==='budget_autolink_preview')$need='admin';$s->permission($u,$p,$need);
    if($action==='project_cover_upload'||$action==='project_cover_remove'){
        json_response(ProjectCovers::update($s,$u,$p,$body,$action==='project_cover_upload'));
    }
    if($action==='table_file_parse'){$file=$_FILES['file']??[];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>10*1024*1024)throw new DomainException('Selecione um arquivo de até 10 MB.');$ext=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));if($ext==='xlsx'){if(!class_exists('BudgetImport'))require_once __DIR__.'/app/BudgetImport.php';$rows=BudgetImport::read($file['tmp_name']);}elseif($ext==='csv'||$ext==='txt'){$raw=(string)file_get_contents($file['tmp_name']);if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);if(!mb_check_encoding($raw,'UTF-8'))$raw=mb_convert_encoding($raw,'UTF-8','Windows-1252');$lines=preg_split('/\r\n|\n|\r/',$raw);$sep=substr_count($lines[0]??'',';')>=substr_count($lines[0]??'',',')?';':',';$rows=[];foreach($lines as $l)if(trim($l)!=='')$rows[]=str_getcsv($l,$sep,'"','');}else throw new DomainException('Envie a planilha em XLSX ou CSV.');if(count($rows)>20001)throw new DomainException('Limite de 20.000 linhas.');json_response(['rows'=>array_values($rows),'csrf'=>csrf_token()]);}
    if($action==='schedule_file_parse'){$file=$_FILES['file']??[];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>10*1024*1024)throw new DomainException('Selecione um arquivo de até 10 MB.');json_response(['parsed'=>Features24::parseScheduleFile($file['tmp_name'],(string)$file['name']),'csrf'=>csrf_token()]);}
    if($action==='budget_autolink_preview')json_response(['plan'=>Features24::autoLink(Features24::normalize($p),$body),'csrf'=>csrf_token()]);
    if($action==='auto_replan_v2_preview'){if((int)($body['revision']??-1)!==$p['revision'])throw new ConflictException('Prévia desatualizada.');[$next,$log]=Features24::autoReplan(Features24::normalize(ScheduleFeatures::normalize($p)),$body,$u);json_response(['preview'=>Domain::preview($p,$next),'log'=>$log,'compare_revision'=>$p['revision'],'csrf'=>csrf_token()]);}
    if(in_array($action,['copy_catalog','copy_catalog_preview','copy_restrictions'],true)){$source=$s->loadProject(Domain::text($body['source_project_id']??'','obra de origem',36));if(!$source||$source['company_id']!==$p['company_id']||$source['id']===$p['id'])throw new AccessException('Escolha outra obra da mesma empresa.');$s->permission($u,$source);$body['_source']=$source;}
    if($action==='copy_catalog_preview'){if((int)($body['revision']??-1)!==$p['revision'])throw new ConflictException('Prévia desatualizada.');[$next,$record]=CatalogueCopy::apply($p,$body);json_response(['preview'=>Domain::preview($p,$next),'record'=>$record,'compare_revision'=>$p['revision'],'csrf'=>csrf_token()]);}
    if($action==='planning_template_preview'){if((int)($body['revision']??-1)!==$p['revision'])throw new ConflictException('Prévia desatualizada.');$next=PlanningTemplates::apply($p,$body);json_response(['preview'=>Domain::preview($p,$next),'counts'=>$next['_result_record']['counts'],'compare_revision'=>$p['revision'],'csrf'=>csrf_token()]);}
    if($action==='package_launch_preview'){if((int)($body['revision']??-1)!==$p['revision'])throw new ConflictException('Prévia desatualizada.');$next=ScheduleFeatures::packageLaunch($p,$body);json_response(['preview'=>Domain::preview($p,$next),'compare_revision'=>$p['revision'],'csrf'=>csrf_token()]);}
    if($action==='auto_replan_preview'){if((int)($body['revision']??-1)!==$p['revision'])throw new ConflictException('Prévia desatualizada.');$next=ScheduleFeatures::autoReplan($p,$body);json_response(['preview'=>Domain::preview($p,$next),'compare_revision'=>$p['revision'],'csrf'=>csrf_token()]);}
    if(in_array($action,['macro_preview','replan_preview'],true)){
        if((int)($body['revision']??-1)!==$p['revision'])throw new ConflictException('A obra mudou. Atualize a página para visualizar novamente.');$deps=$action==='replan_preview'?Domain::dependencyChanges($p,$body['dependency_changes']??[]):[];$next=$action==='macro_preview'?Domain::launch($p,$body):Planning::replan($p,$deps&&empty($body['changes'])?[]:Domain::changes($p,$body['changes']??[]),$deps);json_response(['preview'=>Domain::preview($p,$next),'compare_revision'=>$p['revision'],'csrf'=>csrf_token()]);
    }
    // N02: ATUALIZAR grava o carimbo do Dashboard (tabela própria, sem alterar a revisão da obra).
    if($action==='dashboard_refresh'){$today=Domain::date($body['date']??date('Y-m-d'),'data');$s->saveDashboardStamp($p['id'],Indicators::stamp($p,$u,$today));$p=$s->loadProject($p['id']);json_response(project_response($s,$p,$u,null));}
    // 4.4.93: várias atividades numa única gravação (tudo ou nada), com chave de idempotência do lote.
    if($action==='measure_batch'){
        $records=[];$noticeBefore=null;$p=$s->transaction(function($s)use($id,$body,$u,&$records,&$noticeBefore){$p=$s->loadProject($id,true);if(!$p)throw new RuntimeException('Obra não encontrada.',404);$s->permission($u,$p,'measure');$noticeBefore=$p;
            $items=MeasurementBatch::items($body);$key=Domain::text($body['idempotency_key']??'','chave do lote',128);$hash=MeasurementBatch::hash($body);
            $prior=$s->one('SELECT * FROM idempotency WHERE project_id=? AND user_id=? AND request_key=?',[$id,$u['id'],$key]);
            if($prior){if(!hash_equals($prior['payload_hash'],$hash))throw new ConflictException('A chave do lote já foi usada com outro conteúdo.');$records=MeasurementBatch::records($p,$prior['record_id']);$noticeBefore=null;return $p;}
            $rev=(int)($body['revision']??-1);if($rev!==$p['revision'])throw new ConflictException('A obra foi alterada por outra sessão. Atualize antes de salvar.');
            $priorProject=$p;[$p,$records]=MeasurementBatch::apply($p,$items,$u);$s->saveProject($p,$rev);
            $s->query('INSERT INTO idempotency (project_id,user_id,request_key,record_id,payload_hash,created_at) VALUES (?,?,?,?,?,?)',[$id,$u['id'],$key,$records[0]['batch_id'],$hash,gmdate('Y-m-d H:i:s')]);
            $delta=Store::delta($priorProject,$p,['measurements','activities']);
            $s->audit($u,'measure_batch',$p['company_id'],$id,['revision'=>$p['revision'],'batch_id'=>$records[0]['batch_id'],'count'=>count($records),'changes'=>$delta]);return $p;});
        if($noticeBefore&&$noticeBefore['revision']!==$p['revision']){try{Notifications::afterMutation($s,$u,$noticeBefore,$p,'measure_batch');}catch(Throwable $e){error_log('ObraRitmo notificações: '.$e->getMessage());}}
        json_response(project_response($s,$p,$u,null)+['records'=>$records]);
    }
    $record=null;$noticeBefore=null;$p=$s->transaction(function($s)use($id,$action,$body,$u,&$record,&$noticeBefore){$p=$s->loadProject($id,true);if(!$p)throw new RuntimeException('Obra não encontrada.',404);$s->permission($u,$p,required_permission($action,$body));$noticeBefore=$p;
        $hash=null;$key=null;if($action==='measure'){$key=Domain::text($body['idempotency_key']??'','chave da medição',128);$request=$body;unset($request['revision'],$request['csrf'],$request['idempotency_key']);ksort($request);$hash=hash('sha256',json_encode($request,JSON_THROW_ON_ERROR));$prior=$s->one('SELECT * FROM idempotency WHERE project_id=? AND user_id=? AND request_key=?',[$id,$u['id'],$key]);if($prior){if(!hash_equals($prior['payload_hash'],$hash))throw new ConflictException('A chave de medição já foi usada com outro conteúdo.');$record=Domain::find($p,'measurements',$prior['record_id']);return $p;}}
        $rev=(int)($body['revision']??-1);if($rev!==$p['revision'])throw new ConflictException('A obra foi alterada por outra sessão. Atualize antes de salvar.');if(isset($body['compare_revision'])&&(int)$body['compare_revision']!==$rev)throw new ConflictException('A prévia está desatualizada. Gere uma nova comparação.');$priorProject=$p;$p=Domain::mutate($p,$action,$body,$u);$record=$p['_result_record']??null;unset($p['_result_record']);RestrictionLock::check($priorProject,$p,$action,$body);$s->saveProject($p,$rev);
        if($key!==null)$s->query('INSERT INTO idempotency (project_id,user_id,request_key,record_id,payload_hash,created_at) VALUES (?,?,?,?,?,?)',[$id,$u['id'],$key,$record['id'],$hash,gmdate('Y-m-d H:i:s')]);$delta=Store::delta($priorProject,$p,array_merge(Domain::COLLECTIONS,['snapshots','calendar','name','status','start_date','archive_reason','archived_at','restored_at']));$s->audit($u,$action,$p['company_id'],$id,['revision'=>$p['revision'],'collection'=>$body['collection']??null,'record_id'=>$record['id']??$body['id']??null,'changes'=>$delta]);return $p;});
    // Notificações após o commit: uma falha de envio nunca desfaz a operação gravada.
    if($noticeBefore&&$noticeBefore['revision']!==$p['revision']){try{Notifications::afterMutation($s,$u,$noticeBefore,$p,$action);}catch(Throwable $e){error_log('ObraRitmo notificações: '.$e->getMessage());}}
    json_response(project_response($s,$p,$u,$record));
} catch(Throwable $e){api_failure($e);}
