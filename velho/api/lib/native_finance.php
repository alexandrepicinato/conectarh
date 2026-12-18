<?php
declare(strict_types=1);

function native_finance(int $pid,string $month,array $sources = ['custos_reais','financeiro','contratos']): array {
 require_project($pid);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$month);
 if(!$d||$d->format('Y-m-d')!==$month)json_error(400,'Mês inválido.');$month=$d->format('Y-m-01');$cutoff=$d->format('Y-m-t');
 $costs=rows('SELECT c.*,p.nome pacote_nome FROM custos_reais c LEFT JOIN pacotes p ON p.id=c.pacote_id WHERE c.projeto_id=? AND c.mes<=? ORDER BY c.mes,c.id LIMIT 20001',[$pid,$cutoff]);
 if(!in_array('custos_reais',$sources,true))$costs=[];
 $contracts=rows('SELECT c.*,p.nome pacote_nome FROM contratos c LEFT JOIN pacotes p ON p.id=c.pacote_id WHERE c.projeto_id=? AND c.status<>\'cancelado\' AND (c.inicio IS NULL OR c.inicio<=?) ORDER BY c.id LIMIT 20001',[$pid,$cutoff]);
 if(!in_array('contratos',$sources,true))$contracts=[];
 if(count($costs)+count($contracts)>20000)json_error(413,'Muitos registros para uma análise. Filtre ou consolide os lançamentos.');
 $budget=row('SELECT o.* FROM orcamentos o LEFT JOIN orcamento_categorias c ON c.id=o.categoria_id WHERE o.projeto_id=? ORDER BY c.principal DESC,o.id LIMIT 1',[$pid]);$budgetTotal=0;
 if($budget){$level=(int)(row('SELECT MIN(nivel) n FROM orcamento_itens WHERE orcamento_id=?',[$budget['id']])['n']??1);$budgetTotal=(float)(row('SELECT COALESCE(SUM(total),0) n FROM orcamento_itens WHERE orcamento_id=? AND nivel=?',[$budget['id'],$level])['n']??0);}
 $docs=[];$real=0.0;$committed=0.0;
 foreach($costs as $r){$v=(float)$r['valor'];$real+=$v;$docs[]=['tipo'=>'realizado','unidade'=>'Obra','eap'=>$r['pacote_id']?'PAC-'.$r['pacote_id']:'GERAL','descricao'=>$r['descricao']?:($r['pacote_nome']?:'Custo real do app'),'data_emissao'=>$r['mes'],'documento'=>'APP-CUSTO-'.$r['id'],'titulo'=>'Custo real #'.$r['id'],'valor'=>$v,'pago'=>0,'considerar'=>1];}
 foreach($contracts as $r){$v=max(0,(float)$r['valor']-(float)$r['medido']);if($v<=0)continue;$committed+=$v;$docs[]=['tipo'=>'contrato','unidade'=>'Obra','eap'=>$r['pacote_id']?'PAC-'.$r['pacote_id']:'GERAL','descricao'=>$r['objeto']?:($r['pacote_nome']?:'Saldo contratual'),'data_emissao'=>$r['inicio'],'documento'=>'APP-CONTRATO-'.$r['id'],'titulo'=>$r['numero']?:'Contrato #'.$r['id'],'credor'=>$r['fornecedor'],'valor'=>$v,'pago'=>0,'considerar'=>1];}
 if(in_array('financeiro',$sources,true)) {
   foreach(rows("SELECT b.id,b.valor,b.data,l.descricao,l.documento,l.favorecido FROM financeiro_baixas b JOIN financeiro_lancamentos l ON l.id=b.lancamento_id WHERE l.projeto_id=? AND l.tipo='pagar' AND l.cancelado=0 AND b.estornado_em IS NULL AND b.data<=? ORDER BY b.id LIMIT 20001",[$pid,$cutoff]) as $r){$real+=(float)$r['valor'];$docs[]=['tipo'=>'realizado','unidade'=>'Obra','eap'=>'FINANCEIRO','descricao'=>$r['descricao'],'data_emissao'=>$r['data'],'data_pagamento'=>$r['data'],'documento'=>'APP-FIN-BAIXA-'.$r['id'],'titulo'=>$r['documento']?:'Baixa financeira #'.$r['id'],'credor'=>$r['favorecido'],'valor'=>$r['valor'],'pago'=>1,'considerar'=>1];}
 }
 if(count($docs)>20000)json_error(413,'Muitos documentos para uma análise.');
 return ['fontes'=>$sources,'mes'=>$month,'ate'=>$cutoff,'documentos'=>$docs,'resumo'=>['lancamentos_reais'=>count($costs),'contratos'=>count($contracts),'custo_real'=>$real,'saldo_contratual'=>$committed,'orcamento'=>$budgetTotal,'orcamento_id'=>$budget['id']??null],
  'observacao'=>'Custos reais são cumulativos até o mês escolhido. Saldo contratual = valor do contrato menos medido. Orçamento é referência e não vira despesa. Pago é marcado somente para baixas registradas no financeiro. Se o mesmo gasto foi cadastrado em custos reais e financeiro, selecione apenas uma dessas fontes para evitar duplicidade.'];
}
function custos_fontes_app(): void {custos_user();$result=native_finance((int)($_GET['projeto_id']??0),(string)($_GET['mes']??date('Y-m-01')),isset($_GET['fontes'])?explode(',',(string)$_GET['fontes']):['custos_reais','financeiro','contratos']);unset($result['documentos']);json_out($result);}
function custos_importar_app(): void {
 $u=custos_write();$in=input();$pid=(int)($in['projeto_id']??0);$data=native_finance($pid,(string)($in['mes']??date('Y-m-01')),(array)($in['fontes']??['custos_reais','financeiro','contratos']));
 if(!$data['documentos'])json_error(400,'Não há custos, baixas financeiras nem saldos contratuais para importar neste período.');
 $pdo=db();$pdo->beginTransaction();try{
  q('SELECT id FROM projetos WHERE id=? FOR UPDATE',[$pid]);$rev=(int)row('SELECT COALESCE(MAX(revisao),0) n FROM custos_analises WHERE projeto_id=? AND mes=?',[$pid,$data['mes']])['n']+1;
  q('UPDATE custos_analises SET ativa=0 WHERE projeto_id=? AND mes=?',[$pid,$data['mes']]);
  q('INSERT INTO custos_analises (projeto_id,mes,revisao,ativa,tipo_importacao,parametros_json,unidades_json,arquivo,criado_por,criado_em) VALUES (?,?,?,1,?,?,?,?,?,?)',[$pid,$data['mes'],$rev,'app',json_encode(['origem'=>'PrazObra','dados_app'=>$data['resumo'],'capturado_em'=>now()],JSON_UNESCAPED_UNICODE),'["Obra"]','Dados do próprio PrazObra',$u['id'],now()]);
  $id=(int)$pdo->lastInsertId();custos_inserir_docs($id,$data['documentos']);saas_audit('custos.importar_app',['projeto_id'=>$pid,'analise_id'=>$id]);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 json_out(['ok'=>true,'analise_id'=>$id,'resumo'=>$data['resumo']]);
}
