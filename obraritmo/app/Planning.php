<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/integration/EarnedValuePolicy.php';
require_once __DIR__.'/Indicators.php';

/** Deterministic scheduling and reporting. All durations/lags are workdays;
 * restriction offsets and version deviations are calendar days. */
final class Planning
{
    public static function uuid(): string
    {
        $bytes = random_bytes(16); $bytes[6] = chr((ord($bytes[6]) & 15) | 64); $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $s = bin2hex($bytes); return substr($s,0,8).'-'.substr($s,8,4).'-'.substr($s,12,4).'-'.substr($s,16,4).'-'.substr($s,20);
    }
    private static function date(string $date): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new DomainException('Data inválida: '.$date);
        return $date;
    }
    public static function days(string $date, int $n): string { return (new DateTimeImmutable(self::date($date)))->modify(($n >= 0 ? '+' : '').$n.' days')->format('Y-m-d'); }
    public static function calendar(array $p): array
    {
        $c = $p['calendar'] ?? []; $c['weekdays'] = array_values(array_unique(array_map('intval',$c['weekdays'] ?? [1,2,3,4,5])));
        if (!$c['weekdays'] || array_diff($c['weekdays'], range(1,7))) throw new DomainException('Calendário deve conter ao menos um dia útil de 1 a 7.');
        foreach ($c['holidays'] ?? [] as $d) self::date($d);
        return $c;
    }
    public static function working(string $d, array $c): bool
    {
        if (array_key_exists($d,$c['exceptions'] ?? [])) return (bool)$c['exceptions'][$d];
        if (in_array($d,$c['working_dates'] ?? [],true)) return true;
        return in_array((int)(new DateTimeImmutable($d))->format('N'), $c['weekdays'],true) && !in_array($d,$c['holidays'] ?? [],true) && !in_array($d,$c['non_working_dates'] ?? [],true);
    }
    public static function normalize(string $date, array $c, int $direction = 1): string
    {
        self::date($date); for ($i=0;$i<3660;$i++) { if (self::working($date,$c)) return $date; $date=self::days($date,$direction); }
        throw new DomainException('Calendário sem datas úteis no horizonte de dez anos.');
    }
    private static function add(string $date, int $n, array $c): string
    {
        $date = self::normalize($date,$c,$n<0?-1:1); $direction=$n<0?-1:1;
        for($i=0;$i<abs($n);$i++) $date=self::normalize(self::days($date,$direction),$c,$direction);
        return $date;
    }
    public static function distance(string $from,string $to,array $c): int
    {
        if($from===$to) return 0; $direction=$from<$to?1:-1; $count=0; $date=$from;
        for($i=0;$i<36600 && $date!==$to;$i++) { $date=self::days($date,$direction); if(self::working($date,$c)) $count+=$direction; }
        return $count;
    }
    private static function graph(array $activities,array $dependencies): array
    {
        $map=[]; $incoming=[]; $outgoing=[]; $degree=[];
        foreach($activities as $a) { $id=(string)($a['id']??''); if(!$id||isset($map[$id])) throw new DomainException('Atividades devem ter identificadores únicos.'); $map[$id]=$a; $incoming[$id]=[]; $outgoing[$id]=[]; $degree[$id]=0; }
        $seen=[];
        foreach($dependencies as $d) {
            $from=(string)($d['from']??'');$to=(string)($d['to']??'');$type=$d['type']??'FS';
            if(!isset($map[$from],$map[$to])) throw new DomainException('Dependência aponta para uma atividade inexistente.');
            if($from===$to) throw new DomainException('Uma atividade não pode depender de si mesma.');
            if(!in_array($type,['FS','SS','FF','FS_LATENCY'],true)) throw new DomainException('Tipo de dependência inválido.');
            $key=$from.'|'.$to.'|'.$type; if(isset($seen[$key])) throw new DomainException('Dependência duplicada.'); $seen[$key]=true;
            $d['type']=$type; $d['lag']=(int)($d['lag']??0);$incoming[$to][]=$d;$outgoing[$from][]=$d; $degree[$to]++;
        }
        $queue=[];foreach($degree as $id=>$n) if(!$n)$queue[]=$id; $order=[];
        for($i=0;$i<count($queue);$i++){ $id=$queue[$i];$order[]=$id;foreach($outgoing[$id] as $d)if(--$degree[$d['to']]===0)$queue[]=$d['to']; }
        if(count($order)!==count($map)) throw new DomainException('Ciclo detectado nas dependências; nenhuma alteração foi aplicada.');
        return [$map,$incoming,$outgoing,$order];
    }
    private static function successorStart(array $pred,array $succ,array $d,array $c): string
    {
        $lag=(int)($d['lag']??0); $type=$d['type']??'FS';
        if($type==='SS')return self::add($pred['start'],$lag,$c);
        if($type==='FF')return self::add(self::add($pred['end'],$lag,$c),-max(0,(int)$succ['duration']-1),$c);
        return self::add(self::normalize(self::days($pred['end'],1),$c),$lag,$c);
    }
    private static function predecessorLatest(array $succ,array $pred,array $d,array $c): string
    {
        $lag=(int)($d['lag']??0);$type=$d['type']??'FS';
        if($type==='SS')return self::add($succ['late_start'],-$lag,$c);
        if($type==='FF')return self::add(self::add($succ['late_end'],-$lag,$c),-max(0,(int)$pred['duration']-1),$c);
        return self::add(self::add($succ['late_start'],-1-$lag,$c),-max(0,(int)$pred['duration']-1),$c);
    }
    public static function schedule(array $project): array
    {
        $c=self::calendar($project);$project['calendar']=$c;
        [$map,$incoming,$outgoing,$order]=self::graph($project['activities']??[],$project['dependencies']??[]);
        $origin=self::normalize(self::date($project['start_date']??date('Y-m-d')),$c);$conflicts=[];
        foreach($order as $id){
            $a=$map[$id];$duration=(int)($a['duration']??1);if($duration<0||$duration>36600)throw new DomainException('Duração deve estar entre 0 e 36600 dias úteis.');$a['duration']=$duration;
            $a['progress']=self::progress($project,$id,null);$completed=$a['progress']>=100;
            if (!isset($a['constraint_start']) || (isset($a['scheduled_start']) && ($a['start']??null)!==$a['scheduled_start'])) $a['constraint_start']=$a['start']??$origin;
            $start=self::normalize(self::date($a['constraint_start']),$c); $bound=$origin;
            foreach($incoming[$id] as $d) $bound=max($bound,self::successorStart($map[$d['from']],$a,$d,$c));
            if($completed){$a['start']=self::date($a['start']??$start);$a['end']=self::date($a['end']??self::add($start,max(0,$duration-1),$c)); if($bound>$a['start'])$conflicts[]=['activity_id'=>$id,'type'=>'completed_history','message'=>'Execução concluída preservada apesar de divergência com dependência.'];}
            elseif(isset($a['sienge_schedule']) && !$incoming[$id]
                && ($a['start']??null)===$a['sienge_schedule']['start']
                && ($a['end']??null)===$a['sienge_schedule']['end']
                && $a['duration']===$a['sienge_schedule']['duration']
                && $a['constraint_start']===$a['sienge_schedule']['start']) {
                // Preserve the source interval until an explicit local scheduling change.
                $a['start']=self::date($a['sienge_schedule']['start']);$a['end']=self::date($a['sienge_schedule']['end']);
            }
            else {
                unset($a['sienge_schedule']);
                if(!empty($a['fixed_start']) && $bound>$start)throw new DomainException('Conflito de data fixa em '.($a['name']??$id).': dependência exige '.$bound.', mas o início está fixado em '.$start.'.');
                if($incoming[$id] && empty($a['fixed_start'])) {
                    // A sucessora segue o limite calculado das predecessoras nos DOIS sentidos.
                    // Folgas adicionais definidas pelo usuário acompanham o deslocamento.
                    // O antigo "constraint_start" não deve segurar a sucessora na data antiga.
                    // Com folgas desabilitadas a sucessora sempre encosta no limite das predecessoras.
                    $gaps=$project['allow_gaps'] ?? true;
                    if(!empty($a['_explicit_start']) && $gaps) {
                        $a['dependency_delay']=max(0,self::distance($bound,$start,$c));
                    }
                    $delay=$gaps?max(0,(int)($a['dependency_delay']??0)):0;
                    $a['start']=self::add($bound,$delay,$c);
                    $a['dependency_bound']=$bound;
                } else {
                    $a['start']=max($start,$bound);
                    unset($a['dependency_bound']);
                }
                $a['end']=self::add($a['start'],max(0,$duration-1),$c);
            }
            unset($a['_explicit_start']);
            $a['scheduled_start']=$a['start'];$map[$id]=$a;
        }
        $finish=$origin;foreach($map as $a)$finish=max($finish,$a['end']);
        foreach(array_reverse($order) as $id){$a=$map[$id];$latest=self::add($finish,-max(0,$a['duration']-1),$c);foreach($outgoing[$id] as $d)$latest=min($latest,self::predecessorLatest($map[$d['to']],$a,$d,$c));if(!empty($a['fixed_start'])||$a['progress']>=100)$latest=$a['start'];$a['late_start']=$latest;$a['late_end']=self::add($latest,max(0,$a['duration']-1),$c);$a['slack']=max(0,self::distance($a['start'],$latest,$c));$a['critical']=$a['slack']===0 && $a['progress']<100;$map[$id]=$a;}
        $project['activities']=array_values(array_map(fn($a)=>$map[$a['id']],$project['activities']??[]));$project['schedule_conflicts']=$conflicts;$project['finish']=$finish;
        foreach($project['restrictions']??[] as $i=>$r){if(in_array($r['anchor']??'fixed',['start','end'],true)){if(!isset($map[$r['activity_id']??'']))throw new DomainException('Restrição relativa aponta para atividade inexistente.');$project['restrictions'][$i]['due']=self::days($map[$r['activity_id']][$r['anchor']],(int)($r['offset']??0));}}
        return $project;
    }
    /** 4.4.113: $dependencyChanges (já validadas em Domain::dependencyChanges) trocam tipo/defasagem de dependências existentes antes do cálculo — sobreposição de serviços para recuperar prazo. */
    public static function replan(array $project,array $changes,array $dependencyChanges=[]): array
    {
        if($dependencyChanges){$dl=[];foreach($project['dependencies']??[] as $i=>$d)$dl[$d['id']??'']=$i;foreach($dependencyChanges as $dc){$i=$dl[$dc['id']??'']??null;if($i===null)throw new DomainException('Dependência da reprogramação não encontrada.');foreach(['type','lag'] as $key)if(array_key_exists($key,$dc))$project['dependencies'][$i][$key]=$dc[$key];}}
        $lookup=[];foreach($project['activities']??[] as $i=>$a)$lookup[$a['id']]=$i;
        foreach($changes as $change){$id=$change['id']??'';if(!isset($lookup[$id]))throw new DomainException('Atividade da reprogramação não encontrada.');$i=$lookup[$id];$a=$project['activities'][$i];if(self::progress($project,$id,null)>=100&&(isset($change['start'])||isset($change['duration'])))throw new DomainException('Atividade concluída não pode ser reprogramada.');foreach(['start','duration','responsible','name','fixed_start'] as $key)if(array_key_exists($key,$change))$project['activities'][$i][$key]=$change[$key];if(isset($change['start'])){$project['activities'][$i]['constraint_start']=$change['start'];$project['activities'][$i]['_explicit_start']=true;}}
        return self::schedule($project);
    }
    public static function launch(array $project,string $flowId,array $locations,string $start,string $direction='up',int $takt=3): array
    {
        if(!in_array($direction,['up','down'],true)||$takt<1)throw new DomainException('Sentido ou ritmo de lançamento inválido.');
        $flow=null;foreach($project['macroflows']??[] as $f)if($f['id']===$flowId)$flow=$f;if(!$flow)throw new DomainException('Macrofluxo não encontrado.');
        $available=[];foreach($project['locations']??[] as $l)$available[$l['id']]=$l;
        if(!$locations||count(array_unique($locations))!==count($locations))throw new DomainException('Escolha locais únicos para o lançamento.');foreach($locations as $id)if(!isset($available[$id]))throw new DomainException('Local do lançamento não encontrado.');
        usort($locations,fn($a,$b)=>(($available[$a]['order']??0)<=>($available[$b]['order']??0)));if($direction==='down')$locations=array_reverse($locations);
        $nodes=[];foreach($flow['nodes']??[] as $n)$nodes[]=array_merge($n,['start'=>$start,'end'=>$start]);if(!$nodes)throw new DomainException('Macrofluxo vazio.');self::graph($nodes,$flow['edges']??[]);
        $services=[];foreach($project['services']??[] as $s)$services[$s['id']]=$s;$c=self::calendar($project);$start=self::normalize($start,$c);$previous=[];$batch=self::uuid();
        foreach($locations as $index=>$loc){$ids=[];foreach($flow['nodes'] as $n){$s=$services[$n['service_id']??'']??null;if(!$s)throw new DomainException('Serviço do macrofluxo não encontrado.');$id=self::uuid();$ids[$n['id']]=$id;$duration=(int)($n['duration']??$s['duration']??1);$a=['id'=>$id,'service_id'=>$s['id'],'location_id'=>$loc,'package_id'=>$s['package_id']??'','name'=>$n['name']??$s['name'],'duration'=>$duration,'start'=>self::add($start,$index*$takt,$c),'quantity'=>$s['quantity']??1,'unit'=>$s['unit']??'un','responsible'=>$n['responsible']??$s['responsible']??'','color'=>$n['color']??$s['color']??'#337ce8','progress'=>0,'launch_id'=>$batch,'source_macroflow_id'=>$flowId];$project['activities'][]=$a;
                if(isset($previous[$n['id']])){$project['dependencies'][]=['id'=>self::uuid(),'from'=>$previous[$n['id']],'to'=>$id,'type'=>'FS','lag'=>0,'reason'=>'Continuidade da mesma equipe entre locais'];$project['dependencies'][]=['id'=>self::uuid(),'from'=>$previous[$n['id']],'to'=>$id,'type'=>'SS','lag'=>$takt,'reason'=>'Ritmo mínimo de lançamento'];}}
            foreach($flow['edges']??[] as $e)$project['dependencies'][]=['id'=>self::uuid(),'from'=>$ids[$e['from']],'to'=>$ids[$e['to']],'type'=>$e['type']??'FS','lag'=>(int)($e['lag']??0)];$previous=$ids;
        }
        return self::schedule($project);
    }
    /** Cumulative measurement, latest effective reading at cutoff. Correction records never erase history. */
    public static function progress(array $project,string $id,?string $date=null): float
    {
        $activity=null;foreach($project['activities']??[] as $a)if($a['id']===$id)$activity=$a;
        $eligible=[];$superseded=[];
        foreach($project['measurements']??[] as $m)if(($m['activity_id']??'')===$id&&($date===null||($m['date']??'9999-12-31')<=$date)){$eligible[]=$m;if(!empty($m['corrects']))$superseded[$m['corrects']]=true;}
        $eligible=array_values(array_filter($eligible,fn($m)=>!isset($superseded[$m['id']??''])));usort($eligible,fn($a,$b)=>strcmp(($a['date']??'').($a['created_at']??'').($a['id']??''),($b['date']??'').($b['created_at']??'').($b['id']??'')));
        if($eligible){$m=$eligible[count($eligible)-1];$value=array_key_exists('progress',$m)&&$m['progress']!==null?(float)$m['progress']:((float)($activity['quantity']??0)>0?100*(float)($m['quantity']??0)/(float)$activity['quantity']:0);return max(0,min(100,$value));}
        // An unmeasured cached percentage has no historical date and cannot be projected into a time series.
        return $date===null?max(0,min(100,(float)($activity['progress']??0))):0.0;
    }
    public static function snapshot(array $project,string $name,string $kind,string $description,string $author): array
    {
        if(!in_array($kind,['baseline','scenario','backup'],true))throw new DomainException('Tipo de versão inválido.');if(trim($name)==='')throw new DomainException('Informe o nome da versão.');
        $project['snapshots'][]=['id'=>self::uuid(),'name'=>trim($name),'kind'=>$kind,'description'=>$description,'author'=>$author,'created_at'=>gmdate('c'),'activities'=>$project['activities']??[],'dependencies'=>$project['dependencies']??[],'calendar'=>self::calendar($project),'start_date'=>$project['start_date']??date('Y-m-d')];return $project;
    }
    public static function restore(array $project,string $snapshotId,string $author): array
    {
        $version=null;foreach($project['snapshots']??[] as $s)if($s['id']===$snapshotId)$version=$s;if(!$version)throw new DomainException('Versão não encontrada.');
        $current=[];foreach($project['activities']??[] as $a)$current[$a['id']]=$a;$project=self::snapshot($project,'Cópia antes de restaurar '.($version['name']??''),'backup','Cópia automática de segurança',$author);
        $project['activities']=$version['activities'];$project['dependencies']=$version['dependencies'];$project['calendar']=$version['calendar'];$project['start_date']=$version['start_date']??$project['start_date'];$restored=[];
        foreach($project['activities'] as &$a){$restored[$a['id']]=true;$a['progress']=$current[$a['id']]['progress']??0;if(($a['progress']??0)>=100&&isset($current[$a['id']]))foreach(['start','end','duration','actual_start','actual_end'] as $k)if(isset($current[$a['id']][$k]))$a[$k]=$current[$a['id']][$k];}unset($a);
        $referenced=[];foreach($project['resource_allocations']??[] as $allocation)$referenced[$allocation['activity_id']]=true;foreach($project['responsibles']??[] as $person)foreach($person['activity_ids'] as $aid)$referenced[$aid]=true;foreach($project['milestones']??[] as $milestone)if(!empty($milestone['activity_id']))$referenced[$milestone['activity_id']]=true;foreach(['measurements','budget_links'] as $collection)foreach($project[$collection]??[] as $r)$referenced[$r['activity_id']??'']=true;foreach($project['weekly']??[] as $w)foreach($w['commitments']??[] as $r)$referenced[$r['activity_id']??'']=true;
        foreach($current as $id=>$a)if(!isset($restored[$id])&&isset($referenced[$id])){$a['retained_for_records']=true;$project['activities'][]=$a;}
        return self::schedule($project);
    }
    /** Data de fechamento do período mensal: último dia, dia fixo ou última sexta-feira. */
    public static function closure(string $month,?array $rule): string
    {
        $first=new DateTimeImmutable(substr($month,0,7).'-01');$last=$first->modify('last day of this month');$mode=$rule['mode']??'last_day';
        if($mode==='fixed')return $first->modify('+'.(min((int)($rule['day']??25),(int)$last->format('d'))-1).' days')->format('Y-m-d');
        if($mode==='last_friday')return $last->modify('+1 day')->modify('last friday')->format('Y-m-d');
        return $last->format('Y-m-d');
    }
    private static function fraction(array $a,string $date,array $c): float
    {
        if($date<$a['start'])return 0.0;if($date>=$a['end'])return 1.0;if((int)$a['duration']===0)return 1.0;
        return min(1,max(0,(self::distance($a['start'],$date,$c)+1)/max(1,(int)$a['duration'])));
    }
    private static function weights(array $project): array
    {
        $parents=[];foreach($project['budget']??[] as $b)if(!empty($b['parent_id']))$parents[$b['parent_id']]=true;
        $items=[];$budget=0.0;foreach($project['budget']??[] as $b)if(!isset($parents[$b['id']])){$value=(float)($b['quantity']??0)*(float)($b['unit_price']??0);if($value<0)throw new DomainException('Orçamento não aceita valor negativo.');$items[$b['id']]=$value;$budget+=$value;}
        $weights=[];$totals=[];$duplicates=[];$activityIds=array_fill_keys(array_column($project['activities']??[],'id'),true);
        foreach($project['budget_links']??[] as $l){$bid=$l['budget_id']??'';$aid=$l['activity_id']??'';$w=(float)($l['weight']??0);if(!isset($items[$bid]))throw new DomainException('Vínculo de orçamento deve apontar para item folha.');if(!isset($activityIds[$aid]))throw new DomainException('Vínculo de orçamento aponta para atividade inexistente.');if($w<0||$w>1)throw new DomainException('Peso do orçamento deve estar entre zero e um.');$key=$bid.'|'.$aid;if(isset($duplicates[$key]))throw new DomainException('Vínculo de orçamento duplicado.');$duplicates[$key]=true;$totals[$bid]=($totals[$bid]??0)+$w;if($totals[$bid]>1.000001)throw new DomainException('Pesos excedem 100% no item de orçamento '.$bid.'.');$weights[$aid]=($weights[$aid]??0)+$items[$bid]*$w;}
        return [$budget,$weights];
    }
    public static function validateBudget(array $project): void { self::weights($project); }
    public static function metrics(array $project,?string $date=null,bool $includeTrends=true,bool $viewEarnedValue=true): array
    {
        $date=self::date($date??date('Y-m-d'));$c=self::calendar($project);self::weights($project);$activities=Indicators::activities($project);$budget=Indicators::principalBudget($project)['total'];$economic=Indicators::economicWeights($project);[$basisWeights,$basisTotal,$basis]=Indicators::weights($project,$viewEarnedValue);$physical=0.0;$planned=0.0;$total=0.0;$earned=0.0;$plannedEarned=0.0;$last=null;$finish=null;$physicalWeights=[];
        // 4.4.104 · Uma regra só para medições e avanço previsto: as de Indicators::evaluator (as mesmas do curto prazo, do
        // histórico de medições e do IDP). Antes esta função tinha uma segunda implementação, que divergia em três pontos:
        // contava um dia útil a mais quando a atividade começa em dia não útil, não descartava as medições excluídas por
        // correção ("[medição excluída]") e, na tabela mensal, lia a linha de base com o calendário atual.
        $evaluator=Indicators::evaluator($project,$viewEarnedValue);
        $baseline=$evaluator['baseline'];$baseWeights=$evaluator['baseline_weights'];$baseDen=$evaluator['baseline_denominator'];
        $progressFast=static fn(string $id,string $cutoff):float=>100*($evaluator['real'])($id,$cutoff);
        $fractionFast=static fn(array $a,string $at,array $cal,string $cacheKey='current'):float=>($evaluator['frac'])($a,$at,$cacheKey==='baseline'?'b':'c');
        // Avanço físico/previsto: mesma ponderação de Indicators::weights (valor do orçamento principal ou duração útil).
        foreach($activities as $a){$physicalWeights[$a['id']]=max(1,(float)($a['duration']??1));$w=(float)($basisWeights[$a['id']]??0);$p=$progressFast($a['id'],$date)/100;$f=$fractionFast($a,$date,$c);$physical+=$w*$p;$planned+=$w*$f;$earned+=($economic[$a['id']]??0)*$p;$plannedEarned+=($economic[$a['id']]??0)*$f;$finish=$finish===null?$a['end']:max($finish,$a['end']);}$total=$basisTotal;
        // N03: valor agregado = % realizado × orçamento (regra de Indicators::earnedValue); sem vínculos a soma ponderada por valor dava 0.
        if($basis!=='economic'&&$budget>0&&$total>0){$earned=$budget*$physical/$total;$plannedEarned=$budget*$planned/$total;}
        foreach($project['measurements']??[] as $m)if($m['date']<=$date)$last=$last===null?$m['date']:max($last,$m['date']);
        // IDP na data da última medição: regra única em Indicators::idp (ver summary abaixo).
        $sums=array_fill_keys(['paid','actual','committed','remaining','stock'],0.0);foreach($project['costs']??[] as $cost)if(($cost['date']??'')<=$date&&isset($sums[$cost['kind']??'']))$sums[$cost['kind']]+=(float)$cost['amount'];
        $pending=0;$overdue=0;foreach($project['restrictions']??[] as $r)if(($r['status']??'todo')!=='done'){$pending++;if(!empty($r['due'])&&$r['due']<$date)$overdue++;}
        $weekStart=(int)($c['week_start']??1);if($weekStart<1||$weekStart>7)$weekStart=1;$offset=((int)(new DateTimeImmutable($date))->format('N')-$weekStart+7)%7;$week=self::days($date,-$offset);$weekEnd=self::days($week,6);$commitments=[];$planWeek=null;
        foreach($project['weekly']??[] as $w)if(($w['week']??'')===$week&&($w['approved']??false))$planWeek=$w;
        foreach($planWeek['commitments']??[] as $r)$commitments[$r['activity_id']]=$r;
        // 4.4.104: semana sem plano aprovado — o PPC vem das atividades previstas no cronograma e das medições reais
        // (regra única em Indicators::weekCommitments); semana futura ou anterior à 1ª medição continua sem PPC.
        $ppcSource=$planWeek?'plan':'none';
        // 4.4.105: resultado da semana anterior (fechada), para a tela não ficar só com o 0% de uma semana que acabou de começar.
        $previousWeek=null;$pw=self::days($week,-7);$pc=Indicators::weekCommitments($project,$pw,min($date,date('Y-m-d')),true,$evaluator);
        if($pc['source']!=='none'){$pr=Indicators::weekResult($project,$pw,$pc['commitments'],min($date,date('Y-m-d')),$evaluator);$previousWeek=['week'=>$pw,'end'=>self::days($pw,6),'ppc'=>$pr['ppc'],'adherence'=>$pr['adherence'],'total'=>$pr['total'],'met'=>$pr['met'],'source'=>$pc['source']];}
        if(!$planWeek){$auto=Indicators::weekCommitments($project,$week,min($date,date('Y-m-d')),true);$ppcSource=$auto['source'];foreach($auto['commitments'] as $r)$commitments[$r['activity_id']]=$r;}
        $met=0;$weeklyActual=0.0;$weeklyPlanned=0.0;$measurementCutoff=min($date,$weekEnd);
        foreach($commitments as $id=>$r){$initial=(float)($r['initial']??$progressFast($id,self::days($week,-1)));$target=(float)($r['target']??$initial);$plannedDelta=max(0,$target-$initial);$actualDelta=max(0,$progressFast($id,$measurementCutoff)-$initial);if($actualDelta+0.000001>=$plannedDelta)$met++;$weight=$physicalWeights[$id]??1;$weeklyPlanned+=$weight*$plannedDelta;$weeklyActual+=$weight*$actualDelta;}
        $baseMap=[];foreach($baseline['activities']??[] as $a)$baseMap[$a['id']]=$a;$deviations=[];foreach($activities as $a){$b=$baseMap[$a['id']]??null;$deviations[]=['id'=>$a['id'],'days'=>$b?(int)(new DateTimeImmutable($b['end']))->diff(new DateTimeImmutable($a['end']))->format('%r%a'):null];}
        $curve=[];if($includeTrends&&$activities){$start=min(array_column($activities,'start'));if($baseline&&!empty($baseline['activities']))$start=min($start,min(array_column($baseline['activities'],'start')));$end=max($date,$finish);$span=(int)(new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->format('%a');$step=max(1,(int)ceil($span/730));$d=$start;
            for($i=0;$i<733;$i++){ $cv=0.0;$bv=0.0;$av=0.0;$den=$basisTotal;foreach($activities as $a){$weight=(float)($basisWeights[$a['id']]??0);$cv+=$weight*$fractionFast($a,$d,$c);$av+=$weight*$progressFast($a['id'],min($d,$date))/100;}foreach($baseWeights as $bid=>$bwt)if($bwt>0&&isset($baseMap[$bid]))$bv+=$bwt*$fractionFast($baseMap[$bid],$d,$c,'baseline');$curve[]=['date'=>$d,'baseline'=>$baseline&&$baseDen>0?100*$bv/$baseDen:null,'planned'=>$den>0?100*$cv/$den:null,'actual'=>$d<=$date&&$den>0?100*$av/$den:null];if($d===$end)break;$d=min($end,self::days($d,$step));}}
        $monthly=[];$previousBaseline=0.0;$previousPlanned=0.0;$previousActual=0.0;$previousCut=null;
        if($includeTrends&&$activities){$month=substr($start,0,7).'-01';for($i=0;$i<1200&&$month<=$end;$i++){$monthEnd=self::closure($month,$project['month_closure']??null);$cutoff=min($monthEnd,$date);$den=$basisTotal;$pv=0.0;$bv=0.0;$av=0.0;$monthCosts=array_fill_keys(['paid','actual','committed','remaining','stock'],0.0);foreach($activities as $a){$weight=(float)($basisWeights[$a['id']]??0);$pv+=$weight*$fractionFast($a,$monthEnd,$c);$av+=$weight*$progressFast($a['id'],$cutoff)/100;}foreach($baseWeights as $bid=>$bwt)if($bwt>0&&isset($baseMap[$bid]))$bv+=$bwt*$fractionFast($baseMap[$bid],$monthEnd,$c,'baseline');foreach($project['costs']??[] as $cost)if(($previousCut===null?($cost['date']??'')>=$month:($cost['date']??'')>$previousCut)&&($cost['date']??'')<=$cutoff&&isset($monthCosts[$cost['kind']??'']))$monthCosts[$cost['kind']]+=(float)$cost['amount'];$monthly[]=array_merge(['month'=>substr($month,0,7),'planned'=>$den>0?100*($pv-$previousPlanned)/$den:null,'baseline'=>$baseline&&$baseDen>0?100*($bv-$previousBaseline)/$baseDen:null,'actual'=>$month<=$date&&$den>0?100*($av-$previousActual)/$den:null,'planned_accumulated'=>$den>0?100*$pv/$den:null,'actual_accumulated'=>$month<=$date&&$den>0?100*$av/$den:null],['paid'=>$monthCosts['paid'],'actual_cost'=>$monthCosts['actual'],'committed'=>$monthCosts['committed'],'remaining'=>$monthCosts['remaining'],'stock'=>$monthCosts['stock']]);$previousBaseline=$bv;$previousPlanned=$pv;$previousActual=$av;$previousCut=$monthEnd;$month=(new DateTimeImmutable($month))->modify('+1 month')->format('Y-m-d');}}
        $n=count($commitments);$ppc=$n?100*$met/$n:null;$adherence=$weeklyPlanned>0?100*$weeklyActual/$weeklyPlanned:null;
        $summary=Indicators::summary($project,$date,$viewEarnedValue);
        $result = array_merge(['curve_basis'=>$basis,'progress_basis'=>$basis,'date'=>$date,'physical'=>$total>0?100*$physical/$total:null,'planned'=>$total>0?100*$planned/$total:null,'idp'=>$summary['idp'],'idp_date'=>$summary['idp_date'],'delay_days'=>$summary['delay_days'],'baseline_finish'=>$summary['baseline_finish'],'summary'=>$summary,'budget_categories'=>['categories'=>Indicators::budgetCategories($project),'sources'=>array_values(array_map(fn($x)=>$x+['label'=>Indicators::sourceLabel($x['source'])],Indicators::budgetSources($project)))],'late_activities'=>$summary['late'],'measurement_history'=>Indicators::measurementHistory($project,$viewEarnedValue),'dashboard_stamp'=>Indicators::stampStatus($project)+($viewEarnedValue&&isset($project['dashboard_stamp']['summary'])?['summary'=>Indicators::stampSummary($project['dashboard_stamp']['summary'])]:[]),'month_closure'=>$project['month_closure']??['mode'=>'last_day'],'budget'=>$budget,'earned'=>$earned,'planned_earned'=>$plannedEarned,'trend'=>$sums['committed']+$sums['remaining'],'idc'=>$sums['paid']>0?$earned/$sums['paid']:null,'finish'=>Indicators::currentFinish($project),'last_measurement'=>$summary['last_measurement'],'pending_restrictions'=>$pending,'overdue_restrictions'=>$overdue,'ppc'=>$ppc,'adherence'=>$adherence,'curve'=>$curve,'monthly'=>$monthly,'deviations'=>$deviations,'ppc_source'=>$ppcSource,'weekly'=>['week'=>$week,'end'=>$weekEnd,'ppc'=>$ppc,'total'=>$n,'met'=>$met,'planned_delta'=>$weeklyPlanned,'actual_delta'=>$weeklyActual,'adherence'=>$adherence,'source'=>$ppcSource,'previous'=>$previousWeek],'formula_notes'=>['physical'=>'Com orçamento principal vinculado: valor agregado ÷ orçamento principal (como no Prevision). Sem vínculo ou sem permissão financeira: percentuais ponderados pela duração útil.','planned'=>'Mesma ponderação física, avanço linear em dias úteis entre início e fim.','curve'=>($viewEarnedValue&&$budget>0)?'Curva econômica: valor agregado/base/previsto dividido pelo orçamento folha total; itens sem vínculo contribuem zero.':'Curva física ponderada pela duração; realizado usa medições até cada data.','earned'=>'Soma dos valores de itens folha × peso do vínculo × medição acumulada; cada item limitado a 100% de peso.','trend'=>'Comprometido + a comprometer.','idc'=>'Valor agregado / valor pago; custo por competência exibido separadamente como realizado.','ppc'=>'Compromissos cujo avanço no período alcançou target − initial / total de compromissos. Com plano semanal aprovado valem os compromissos do plano; sem plano, valem as atividades da semana (com período nela ou atrasadas e não concluídas): cumpre quem chega ao previsto acumulado do cronograma no fim da semana, pelas medições reais. Tarefas avulsas não entram.','adherence'=>'Avanço medido no período / avanço comprometido no período, ponderado pela duração útil; pode ultrapassar 100%.','snapshot'=>'Versão inclui atividades, dependências, calendário e início da obra; restauração preserva medições, orçamento e compromissos.','monthly'=>'Avanço incremental e acumulado mensal na mesma ponderação da Curva S; pagos e realizados de cada mês pelo tipo e data do lançamento.','deviations'=>'Diferença de término em dias corridos em relação à última linha de base.','idp'=>'IDP = valor agregado ÷ valor planejado (previsto do cronograma vigente) na data da última medição; peso = orçamento principal (sem vínculo: duração útil).','delay'=>'Atraso = fim atual − fim da linha de base ativa, em dias corridos (negativo = adiantado).','late'=>'Atrasadas = atividades com término previsto anterior à última medição e avanço < 100%.','null'=>'Divisão por zero e ausência de compromisso: não aplicável.']],$sums);
        return $viewEarnedValue ? $result : EarnedValuePolicy::filter($result);
    }
}
