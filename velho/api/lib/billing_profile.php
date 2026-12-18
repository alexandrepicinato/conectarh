<?php
declare(strict_types=1);

function billing_document_valid(string $document, string $type): bool {
  if ($type==='PF') {
    if (!preg_match('/^\d{11}$/',$document)||preg_match('/^(\d)\1+$/',$document))return false;
    for($n=9;$n<11;$n++){ $sum=0;for($i=0;$i<$n;$i++)$sum+=(int)$document[$i]*($n+1-$i);$digit=($sum*10)%11;$digit=$digit===10?0:$digit;if($digit!==(int)$document[$n])return false; }
    return true;
  }
  if(!preg_match('/^[A-Z0-9]{12}\d{2}$/',$document)||preg_match('/^(\d)\1+$/',$document))return false;
  foreach([[5,4,3,2,9,8,7,6,5,4,3,2],[6,5,4,3,2,9,8,7,6,5,4,3,2]] as $offset=>$weights){$sum=0;foreach($weights as $i=>$weight)$sum+=(ord($document[$i])-48)*$weight;$remainder=$sum%11;$digit=$remainder<2?0:11-$remainder;if($digit!==(int)$document[12+$offset])return false;}
  return true;
}
function billing_profile(array $raw): array {
  $limits=['tipo_pessoa'=>2,'documento'=>30,'razao_social'=>160,'nome_fantasia'=>160,'inscricao_municipal'=>40,'inscricao_estadual'=>40,'email_financeiro'=>190,'email_nfse'=>190,'telefone'=>40,'responsavel'=>160,'cep'=>12,'logradouro'=>160,'numero'=>20,'complemento'=>100,'bairro'=>100,'municipio'=>100,'uf'=>2,'codigo_ibge'=>7,'observacoes_nfse'=>500];
  $b=[];foreach($limits as $key=>$limit){$value=trim((string)($raw[$key]??''));if(mb_strlen($value)>$limit)json_error(400,'Campo de faturamento excede o tamanho permitido: '.$key);$b[$key]=$value;}
  $b['tipo_pessoa']=strtoupper($b['tipo_pessoa']);$b['documento']=strtoupper(preg_replace('/[^A-Za-z0-9]/','',$b['documento']));$b['cep']=preg_replace('/\D/','',$b['cep']);$b['uf']=strtoupper($b['uf']);
  if(!in_array($b['tipo_pessoa'],['PF','PJ'],true)||!billing_document_valid($b['documento'],$b['tipo_pessoa']))json_error(400,'CPF/CNPJ inválido nos dados de faturamento.');
  foreach(['razao_social','responsavel','logradouro','numero','bairro','municipio'] as $key)if($b[$key]==='')json_error(400,'Preencha o campo de faturamento: '.$key);
  foreach(['email_financeiro','email_nfse'] as $key)if(!filter_var($b[$key],FILTER_VALIDATE_EMAIL))json_error(400,'Informe um e-mail válido para '.$key);
  if(!preg_match('/^\d{8}$/',$b['cep'])||!preg_match('/^\d{7}$/',$b['codigo_ibge']))json_error(400,'Informe CEP com 8 dígitos e código IBGE com 7 dígitos.');
  if(!in_array($b['uf'],['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'],true))json_error(400,'UF inválida.');
  $phone=preg_replace('/\D/','',$b['telefone']);if(strlen($phone)<10||strlen($phone)>13)json_error(400,'Telefone de faturamento inválido.');
  $b['pais']='BR';$b['retencao_iss']=in_array($raw['retencao_iss']??'', ['nao_informado','sim','nao'],true)?$raw['retencao_iss']:'nao_informado';
  return $b;
}
