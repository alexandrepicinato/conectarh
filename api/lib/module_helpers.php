<?php
declare(strict_types=1);
function app_date(string $value): string {$d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$d||$d->format('Y-m-d')!==$value)json_error(400,'Data inválida.');return $value;}
function app_text($value,int $max=300): string {$s=trim((string)$value);if(mb_strlen($s)>$max)json_error(400,'Texto excede o tamanho permitido.');return $s;}
function app_resource(string $table,int $id): array {
 if(!in_array($table,['qualidade_fichas','diarios_obra','financeiro_lancamentos'],true))throw new LogicException('Recurso inválido.');
 $r=row("SELECT * FROM `$table` WHERE id=?",[$id]);if(!$r)json_error(404,'Registro não encontrado.');require_project((int)$r['projeto_id']);return $r;
}
function api_company_auth(): int {
 $slug=(string)($_SERVER['HTTP_X_PRAZOBRA_EMPRESA']??$_SERVER['HTTP_X_PLANORA_EMPRESA']??$_GET['empresa']??'principal');$key=(string)($_SERVER['HTTP_X_API_KEY']??'');
 $e=row('SELECT id FROM saas_empresas WHERE slug=?',[$slug]);
 $cfg=$e?row("SELECT valor FROM configuracoes WHERE empresa_id=? AND chave='integracao_json'",[$e['id']]):null;
 $all=json_decode((string)($cfg['valor']??''),true)?:[];$saved=(string)($all['plataforma']['chave']??'');
 if(!$e||$key===''||$saved===''||!hash_equals($saved,$key))json_error(401,'Empresa ou chave inválida.');
 $GLOBALS['PLANORA_API_EMPRESA']=(int)$e['id'];return (int)$e['id'];
}
