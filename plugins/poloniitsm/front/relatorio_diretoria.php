<?php
/** Poloni ITSM - Portfolio Diretoria v3.0 - somente leitura, IDs aprovados. */
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/inc/includes.php';
global $DB;
if (!Session::haveRightsOr(Project::$rightname, [Project::READALL, Project::READMY])) { Html::displayRightError(); exit; }
function pex($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function pdate($s): string { if (!$s || $s === '0000-00-00 00:00:00') return 'Não informada'; $t = strtotime((string)$s); return $t ? date('d/m/Y', $t) : 'Não informada'; }
function pquery($sql): array { global $DB; $r=$DB->doQuery($sql); if ($r===false) throw new RuntimeException('Consulta SQL indisponível'); $a=[]; while ($x=$DB->fetchAssoc($r)) $a[]=$x; return $a; }
function pname($r,$prefix): string { $v=trim((string)($r[$prefix.'_firstname']??'').' '.(string)($r[$prefix.'_realname']??'')); return $v ?: ((string)($r[$prefix.'_login']??'') ?: 'Não atribuído'); }
function ppercent($v): int { return min(100,max(0,(int)$v)); }
function pstage($t): string { $p=ppercent($t['percent_done']); return $p===100?'Concluída':($p>0?'Em andamento':'Não iniciada'); }
function pdue($t): bool { $d=$t['plan_end_date']??null; return (bool)($d && strtotime((string)$d)!==false && strtotime((string)$d)<strtotime('today') && ppercent($t['percent_done'])<100); }
function progress($n): string {return '<div class="pex-progress"><div style="width:'.ppercent($n).'%"></div></div>';}
function pill($t): string {return '<span class="pex-pill">'.pex($t).'</span>';}
$groups = [
 ['name'=>'Raio X Poloni','scope'=>'Mapeamentos por área, oportunidades e pendências identificadas.','ids'=>[1]],
 ['name'=>'Tudo em Um Clique','scope'=>'Centralização das ferramentas e serviços digitais internos.','ids'=>[4,3,5,10,16,21]],
 ['name'=>'APP Fábio','scope'=>'Evolução da aplicação e modernização do Logís.','ids'=>[9,2]],
 ['name'=>'Atualização Softran para XT','scope'=>'Mapeamento, homologação e transição conforme registros do TMS.','ids'=>[6]],
 ['name'=>'Fluxo de Compras + Inventário Completo','scope'=>'Fluxo de compras, estruturação e inventário de estoque.','ids'=>[18,20]],
 ['name'=>'Dados','scope'=>'Mapeamento e estruturação dos dados corporativos.','ids'=>[8]],
];
$names=[1=>'Inovação Tecnologica Poloni · ESPTI',4=>'Intranet Poloni',3=>'Desenvolvimento do CRM Polaris',5=>'Implementação do Smart Guide',10=>'Automações digitais de processos',16=>'Implementação do papyrus',9=>'Mapeamento App Poloni',2=>'Projeto Logís TMS',6=>'Mapeamento TMS SofTran',18=>'Processo de Compras - TMS - Reestruturação',20=>'Inventário e Reestruturação do Estoque',8=>'Mapeamento Dados',21=>'Projeto GLPI'];
$ids=array_keys($names); $idSql=implode(',',$ids);
$projects=[]; $taskBy=[]; $team=[]; $taskTeam=[]; $warnings=[]; $error='';
$filter=max(0,min(6,(int)($_GET['frente']??0)));
$showDetails=(($_GET['detalhes']??'1')!=='0');
$entities=array_values(array_unique(array_filter(array_map('intval',Session::getActiveEntities()),static fn($n)=>$n>=0)));
try {
 if ($entities) {
  $entitySql=implode(',',$entities);
  $prows=pquery("SELECT p.id,p.name,p.users_id,p.percent_done,p.plan_start_date,p.plan_end_date,p.projectstates_id,p.entities_id, s.name AS state_name,u.firstname AS owner_firstname,u.realname AS owner_realname,u.name AS owner_login FROM glpi_projects p LEFT JOIN glpi_projectstates s ON s.id=p.projectstates_id LEFT JOIN glpi_users u ON u.id=p.users_id WHERE p.is_deleted=0 AND p.id IN ($idSql) AND p.entities_id IN ($entitySql)");
  $po=new Project();
  foreach ($prows as $p) { $id=(int)$p['id']; if (!$po->getFromDB($id)||!$po->canViewItem())continue; $p['owner']=pname($p,'owner'); $projects[$id]=$p; }
  if ($projects) {
   $valid=implode(',',array_keys($projects));
   $tr=pquery("SELECT t.id,t.projects_id,t.name,t.users_id,t.percent_done,t.plan_start_date,t.plan_end_date,t.projectstates_id,s.name AS state_name,u.firstname AS owner_firstname,u.realname AS owner_realname,u.name AS owner_login FROM glpi_projecttasks t LEFT JOIN glpi_projectstates s ON s.id=t.projectstates_id LEFT JOIN glpi_users u ON u.id=t.users_id WHERE t.is_deleted=0 AND t.projects_id IN ($valid) ORDER BY t.projects_id,t.plan_end_date,t.id LIMIT 6001");
   if(count($tr)>6000)throw new RuntimeException('Mais de 6000 tarefas: exportação interrompida por segurança.');
   $to=new ProjectTask();
   foreach($tr as $t){if(!$to->getFromDB((int)$t['id'])||!$to->canViewItem())continue; $t['owner']=pname($t,'owner'); $taskBy[(int)$t['projects_id']][]=$t;}
   $rows=pquery("SELECT pt.projects_id,pt.itemtype,pt.items_id,u.firstname,u.realname,u.name AS login,g.name AS group_name FROM glpi_projectteams pt LEFT JOIN glpi_users u ON pt.itemtype='User' AND u.id=pt.items_id LEFT JOIN glpi_groups g ON pt.itemtype='Group' AND g.id=pt.items_id WHERE pt.projects_id IN ($valid)");
   foreach($rows as $r){$pid=(int)$r['projects_id'];$value=$r['itemtype']==='User' ? pname(['p_firstname'=>$r['firstname'],'p_realname'=>$r['realname'],'p_login'=>$r['login']],'p') : (($r['itemtype']==='Group') ? ('Grupo: '.$r['group_name']) : ''); if($value!=='')$team[$pid][$r['itemtype'].':'.$r['items_id']]=$value;}
   $tids=[];foreach($taskBy as $arr)foreach($arr as $t)$tids[]=(int)$t['id'];
   if($tids){$ttSql=implode(',',$tids);$rows=pquery("SELECT tt.projecttasks_id,tt.itemtype,tt.items_id,u.firstname,u.realname,u.name AS login,g.name AS group_name FROM glpi_projecttaskteams tt LEFT JOIN glpi_users u ON tt.itemtype='User' AND u.id=tt.items_id LEFT JOIN glpi_groups g ON tt.itemtype='Group' AND g.id=tt.items_id WHERE tt.projecttasks_id IN ($ttSql)");foreach($rows as $r){$value=$r['itemtype']==='User'?pname(['p_firstname'=>$r['firstname'],'p_realname'=>$r['realname'],'p_login'=>$r['login']],'p'):($r['itemtype']==='Group'?'Grupo: '.$r['group_name']:'');if($value!=='')$taskTeam[(int)$r['projecttasks_id']][$r['itemtype'].':'.$r['items_id']]=$value;}}
  }
 }
} catch(Throwable $ex){error_log('poloni diretoria v2: '.$ex->getMessage());$error='Falha ao consultar projetos, tarefas ou equipes. Consulte logs do GLPI.';}
$visible=[];foreach($groups as $k=>$g){if($filter && $filter!==$k+1)continue;$visible[$k]=$g;}
$stats=[];$overall=['projects'=>0,'tasks'=>0,'done'=>0,'running'=>0,'todo'=>0,'overdue'=>0];
foreach($visible as $k=>$g){$s=['projects'=>0,'tasks'=>0,'done'=>0,'running'=>0,'todo'=>0,'overdue'=>0];foreach($g['ids'] as $id){if(!isset($projects[$id]))continue;$s['projects']++;foreach($taskBy[$id]??[] as $t){$s['tasks']++;if(pstage($t)==='Concluída')$s['done']++;elseif(pstage($t)==='Em andamento')$s['running']++;else $s['todo']++;if(pdue($t))$s['overdue']++;}}$stats[$k]=$s;foreach($s as $name=>$v)$overall[$name]+=$v;}
Html::header('Portfólio estratégico - Diretoria Poloni',$_SERVER['PHP_SELF'],'tools','Project');
?>
<style>
.pex{max-width:1600px;margin:20px auto 80px;padding:0 18px;color:#24364b}.pex-hero{border-radius:16px;background:linear-gradient(115deg,#14344e,#28607a);padding:24px;color:white}.pex-hero h1{color:white;margin:0 0 5px}.pex-small{font-size:12px;color:#728194}.pex-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin:18px 0}.pex-kpi,.pex-card,.pex-section{background:white;border:1px solid #dbe3eb;border-radius:12px}.pex-kpi{padding:14px}.pex-kpi b{display:block;font-size:27px}.pex-kpi small{color:#6b7d8f}.pex-section{padding:19px;margin:20px 0;break-inside:avoid-page}.pex-section h2{font-size:22px;margin:0}.pex-rows{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.pex-card{padding:13px;margin:12px 0;break-inside:avoid-page}.pex-row{display:flex;gap:12px;justify-content:space-between;align-items:center;flex-wrap:wrap}.pex-pill{display:inline-block;border:1px solid #dbe4ec;border-radius:30px;padding:3px 9px;font-size:12px;background:#f2f5f8}.pex-progress{height:9px;background:#e8edf2;border-radius:20px;overflow:hidden;margin:6px 0}.pex-progress>div{height:100%;background:#337fa0}.pex-charts{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:20px 0}.pex-chart{border:1px solid #dbe3eb;background:white;padding:18px;border-radius:12px}.pex-bars{display:grid;gap:9px}.pex-baritem{display:grid;grid-template-columns:minmax(100px,1fr) 2fr 36px;align-items:center;gap:9px;font-size:13px}.pex-bartrack{height:15px;background:#edf1f5;border-radius:14px;overflow:hidden}.pex-bartrack>div{height:100%;background:#2b7da2}.pex-donut{width:180px;height:180px;display:block;margin:8px auto;transform:rotate(-90deg)}.pex-legend{display:flex;gap:12px;justify-content:center;flex-wrap:wrap;font-size:12px}.pex-dot{width:10px;height:10px;display:inline-block;margin-right:4px;border-radius:50%}.pex-kanban{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.pex-column{background:#f5f7fa;border:1px solid #e0e6ed;border-radius:10px;padding:10px;min-width:0}.pex-column h4{font-size:14px;font-weight:700}.pex-task{background:white;border:1px solid #e1e7ed;border-radius:9px;padding:10px;margin:8px 0;break-inside:avoid-page;font-size:13px;overflow-wrap:anywhere}.pex-task a,.pex-card a{color:#176084}.pex-task .pex-progress{height:6px}.pex-overdue{color:#bb3d35;font-weight:700}.pex-meta{font-size:12px;color:#728194}.pex-empty{color:#8a96a4;font-size:13px}.pex-table{width:100%;border-collapse:collapse;font-size:12px}.pex-table th,.pex-table td{padding:8px;border-bottom:1px solid #e8edf2;vertical-align:top;text-align:left}.pex-table th{background:#f3f7fa}.pex-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:16px 0}.pex-notice{background:#fff8eb;border:1px solid #efdbaf;border-radius:9px;padding:10px;margin:10px 0}.pex-status{font-size:12px;color:#6c7785}.pex-section details summary{cursor:pointer;color:#204e70;font-weight:600}
.pex details.pex-group{border:1px solid #dbe3eb;border-radius:14px;background:white;margin:17px 0;overflow:hidden}
.pex details.pex-group>.pex-group-summary{cursor:pointer;list-style:none;padding:20px;display:block;background:#f8fbfd}
.pex details.pex-group>.pex-group-summary::-webkit-details-marker,.pex details.pex-project>summary::-webkit-details-marker{display:none}
.pex-group-summary:before,.pex-project>summary:before{content:"▸";color:#246889;margin-right:8px;font-size:17px}
.pex-group[open]>.pex-group-summary:before,.pex-project[open]>summary:before{content:"▾"}
.pex-group-content{padding:0 18px 18px}.pex-group .pex-section{border:0;margin:0;padding:0}
.pex-project[hidden]{display:none!important}.pex-project{background:white;border:1px solid #dbe3eb;border-radius:11px;margin:10px 0;overflow:hidden;break-inside:avoid-page}
.pex-project>summary{cursor:pointer;padding:13px;list-style:none}
.pex-project-body{padding:12px 15px;border-top:1px solid #e1e8ee}
.pex-project>summary a{font-size:16px;font-weight:700}
.pex-mini-table{width:100%;border-collapse:collapse;font-size:12px}
.pex-mini-table td,.pex-mini-table th{padding:7px;border-bottom:1px solid #e7ecf1;text-align:left}
.pex-task-link{color:#176084;text-decoration:underline}
.pex-hint{font-size:12px;color:#64748b;margin-top:6px}
.pex-task-row[hidden],.pex-task[hidden]{display:none!important}
.pex-tools{display:flex;gap:7px;flex-wrap:wrap;margin:12px 0}
.pex-tools button{font-size:13px}
.pex-section h3{font-size:17px}
.pex-card h3{font-size:16px;margin:0 0 8px}
@media(max-width:1000px){.pex-kpis{grid-template-columns:repeat(3,1fr)}.pex-rows,.pex-charts{grid-template-columns:1fr}.pex-kanban{grid-template-columns:1fr}}@page{size:A4 landscape;margin:10mm}@media print{.pex{padding:0;margin:0;max-width:none}.pex-hero,.pex-bartrack>div,.pex-progress>div{print-color-adjust:exact;-webkit-print-color-adjust:exact}.pex-no-print,.sidebar,.navbar{display:none!important}.pex-kpis{grid-template-columns:repeat(6,minmax(0,1fr))}.pex-charts{grid-template-columns:1fr 1fr}.pex-kanban{grid-template-columns:repeat(3,minmax(0,1fr))}.pex-section{break-inside:auto}.pex-task,.pex-card{break-inside:avoid}details>div{display:block!important}.pex-group,.pex-project{display:block!important}.pex-group>.pex-group-summary,.pex-project>summary{background:#fff!important}.pex-group-content,.pex-project-body{display:block!important}.pex-group[open]>.pex-group-summary:before,.pex-project[open]>summary:before{content:""}}
</style>
<div class="pex">
 <div class="pex-hero"><h1>Portfólio Estratégico de Projetos</h1><div>Transportes Poloni · Diretoria · Dados consultados em <?=pex(date('d/m/Y H:i'))?></div></div>
 <?php if($error):?><div class="alert alert-danger"><?=pex($error)?></div><?php endif;?>
 <form method="get" class="pex-actions pex-no-print"><label>Frente: <select name="frente" class="form-select" style="display:inline-block;width:auto"><option value="0">Todas as frentes</option><?php foreach($groups as $i=>$g):?><option value="<?=$i+1?>" <?=$filter===$i+1?'selected':''?>><?=pex(($i+1).' - '.$g['name'])?></option><?php endforeach;?></select></label><label><input type="checkbox" name="detalhes" value="1" <?=$showDetails?'checked':''?>> Mostrar tarefas</label><button type="submit" class="btn btn-primary">Aplicar</button><button type="button" class="btn btn-outline-primary" onclick="window.print()">Exportar PDF / Imprimir</button></form>
 <div class="pex-tools pex-no-print" aria-label="Controles de nível de detalhamento">
 <button class="btn btn-outline-primary" type="button" id="pex-macro">Visão macro (recolher)</button>
 <button class="btn btn-outline-primary" type="button" id="pex-expandgroups">Expandir frentes</button>
 <button class="btn btn-outline-primary" type="button" id="pex-micro">Visão micro (expandir tudo)</button>
 <label for="pex-search" class="visually-hidden">Pesquisar tarefa ou projeto</label><input id="pex-search" type="search" class="form-control" style="max-width:280px" placeholder="Buscar projeto ou tarefa..." autocomplete="off">
 <button class="btn btn-outline-secondary" type="button" id="pex-clear">Limpar busca</button>
 </div>
 <div class="pex-kpis">
 <?php foreach([['Frentes',count($visible)],['Projetos encontrados',$overall['projects']],['Tarefas',$overall['tasks']],['Concluídas',$overall['done']],['Em andamento',$overall['running']],['Atrasadas',$overall['overdue']]] as $pair):?><div class="pex-kpi"><small><?=pex($pair[0])?></small><b><?= (int)$pair[1]?></b></div><?php endforeach;?></div>
 <?php $sum=$overall['tasks'];$dd=$overall['done'];$rr=$overall['running'];$nn=$overall['todo'];$circ=2*M_PI*68;$x=0;$segments=[];foreach([['n'=>$dd,'c'=>'#2c9676'],['n'=>$rr,'c'=>'#d9a341'],['n'=>$nn,'c'=>'#a8b3c1']] as $part){$length=$sum?($part['n']/$sum)*$circ:0;$segments[]=['c'=>$part['c'],'len'=>$length,'offset'=>-$x];$x+=$length;} ?>
 <div class="pex-charts">
 <div class="pex-chart"><h3>Distribuição de tarefas por etapa</h3><svg class="pex-donut" viewBox="0 0 180 180" role="img" aria-label="Distribuição das tarefas"><circle cx="90" cy="90" r="68" fill="none" stroke="#ecf0f4" stroke-width="25"/><?php foreach($segments as $seg):?><circle cx="90" cy="90" r="68" fill="none" stroke="<?=pex($seg['c'])?>" stroke-width="25" stroke-dasharray="<?=round($seg['len'],3)?> <?=round($circ,3)?>" stroke-dashoffset="<?=round($seg['offset'],3)?>"/><?php endforeach;?></svg><div class="pex-legend"><span><i class="pex-dot" style="background:#2c9676"></i>Concluídas: <?=$dd?></span><span><i class="pex-dot" style="background:#d9a341"></i>Andamento: <?=$rr?></span><span><i class="pex-dot" style="background:#a8b3c1"></i>Não iniciadas: <?=$nn?></span></div></div>
 <div class="pex-chart"><h3>Quantidade de tarefas por frente</h3><div class="pex-bars"><?php $mx=max(1,...array_map(static fn($s)=>$s['tasks'],$stats));foreach($visible as $k=>$g):?><div class="pex-baritem"><span><?=pex($g['name'])?></span><div class="pex-bartrack"><div style="width:<?=round(100*$stats[$k]['tasks']/$mx,1)?>%"></div></div><b><?=$stats[$k]['tasks']?></b></div><?php endforeach;?></div><div class="pex-small">As contagens consideram somente projetos e tarefas visíveis ao usuário.</div></div>
 </div>
 <?php foreach($visible as $k=>$g):$s=$stats[$k];$existing=[];foreach($g['ids'] as $id)if(isset($projects[$id]))$existing[]=$id; ?>
 <details class="pex-group" data-front="<?= (int)($k+1) ?>" <?=($filter>0||$k===0)?'open':''?>><summary class="pex-group-summary"><div class="pex-row"><div><div class="pex-small">FRENTE ESTRATÉGICA <?=str_pad((string)($k+1),2,'0',STR_PAD_LEFT)?></div><h2><?=pex($g['name'])?></h2><div class="pex-meta"><?=pex($g['scope'])?></div></div><div><?=pill($s['projects'].' projetos')?> <?=pill($s['tasks'].' tarefas')?> <?=pill($s['done'].' concluídas')?> <?=pill($s['overdue'].' atrasadas')?></div></div>
 </summary><div class="pex-group-content"><section class="pex-section">
 <?php if(!$existing):?><div class="pex-notice">Nenhum projeto dessa frente está acessível nesta sessão do GLPI. Verifique permissões, entidade ativa e IDs.</div><?php endif;?>
 <div class="pex-rows"><?php foreach($g['ids'] as $id):if(!isset($projects[$id])):?><div class="pex-card"><h3><?=pex($names[$id])?> (#<?=$id?>)</h3><div class="pex-notice">Não encontrado ou sem permissão de leitura.</div></div><?php continue;endif;$p=$projects[$id];$tasks=$taskBy[$id]??[];$doneCount=count(array_filter($tasks,static fn($t)=>ppercent($t['percent_done'])===100));$lateCount=count(array_filter($tasks,'pdue')); ?>
 <details class="pex-project" data-project="<?=$id?>"><summary><a href="/front/project.form.php?id=<?=$id?>" target="_blank" rel="noopener" onclick="event.stopPropagation()">#<?=$id?> · <?=pex($p['name'])?></a><div class="pex-hint">Clique na faixa para expandir tarefas; clique no nome para abrir o projeto original.</div><div class="pex-meta">Responsável: <?=pex($p['owner'])?> · Situação GLPI: <?=pex($p['state_name']?:'Não definida')?></div><div class="pex-meta">Planejado: <?=pdate($p['plan_start_date'])?> até <?=pdate($p['plan_end_date'])?></div><div class="pex-row"><strong>Andamento oficial: <?=ppercent($p['percent_done'])?>%</strong><span class="pex-status"><?=count($tasks)?> tarefas · <?=$doneCount?> concluídas · <?=$lateCount?> atrasadas</span></div><?=progress($p['percent_done'])?><div class="pex-meta">Equipe: <?=pex(implode('; ',array_values(array_unique(array_merge([$p['owner']],array_values($team[$id]??[]))))))?></div></summary>
 <div class="pex-project-body"><strong>Tarefas e entregas vinculadas (<?=count($tasks)?>)</strong>
 <div style="overflow-x:auto"><table class="pex-mini-table"><thead><tr><th>Tarefa / entrega</th><th>Responsável / equipe</th><th>Prazo</th><th>Status GLPI</th><th>Conclusão</th></tr></thead><tbody>
 <?php foreach($tasks as $t):$teamNames=array_values($taskTeam[(int)$t['id']]??[]);?>
 <tr class="pex-task-row"><td><a class="pex-task-link" href="/front/projecttask.form.php?id=<?=(int)$t['id']?>" target="_blank" rel="noopener">#<?=(int)$t['id']?> · <?=pex($t['name'])?></a></td>
 <td><?=pex($t['owner'])?><?php if($teamNames):?><div class="pex-meta"><?=pex(implode('; ',$teamNames))?></div><?php endif;?></td>
 <td><?=pdate($t['plan_end_date'])?> <?=pdue($t)?'<span class="pex-overdue">(Atrasada)</span>':''?></td>
 <td><?=pex($t['state_name']?:'Não definido')?></td><td><?=ppercent($t['percent_done'])?>% <?=progress($t['percent_done'])?></td></tr>
 <?php endforeach; if(!$tasks):?><tr><td colspan="5">Sem tarefas visíveis cadastradas.</td></tr><?php endif;?></tbody></table></div>
 <a class="pex-task-link" href="/front/project.form.php?id=<?=$id?>" target="_blank" rel="noopener">Abrir projeto no GLPI</a>
 </div></details>
 <?php endforeach;?></div>
 <?php if($showDetails):$all=[];foreach($existing as $id)foreach($taskBy[$id]??[] as $t){$t['_project_id']=$id;$all[]=$t;} ?>
 <h3 style="font-size:17px;margin-top:16px">Kanban — Tarefas e entregas</h3><div class="pex-small">As colunas são calculadas pelo percentual das tarefas (0%, 1–99%, 100%). A situação oficial do GLPI é exibida em cada cartão; não é modificada.</div>
 <div class="pex-kanban"><?php foreach(['Não iniciada','Em andamento','Concluída'] as $stage):$stageItems=array_values(array_filter($all,static fn($t)=>pstage($t)===$stage));?><div class="pex-column"><h4><?=pex($stage)?> (<?=count($stageItems)?>)</h4><?php if(!$stageItems):?><div class="pex-empty">Nenhuma tarefa nesta etapa.</div><?php endif;?><?php foreach($stageItems as $t):$tm=array_values($taskTeam[(int)$t['id']]??[]);?><article class="pex-task"><a href="/front/projecttask.form.php?id=<?=(int)$t['id']?>" target="_blank" rel="noopener"><strong>#<?=(int)$t['id']?> · <?=pex($t['name'])?></strong></a><div class="pex-meta">Projeto: <?=pex($projects[(int)$t['_project_id']]['name']??'')?></div><div class="pex-meta">Responsável: <?=pex($t['owner'])?></div><?php if($tm):?><div class="pex-meta">Equipe: <?=pex(implode('; ',$tm))?></div><?php endif;?><div class="pex-meta">Situação GLPI: <?=pex($t['state_name']?:'Não definida')?></div><div class="pex-meta">Prazo: <?=pdate($t['plan_end_date'])?><?php if(pdue($t)):?> · <span class="pex-overdue">Atrasada</span><?php endif;?></div><div><strong><?=ppercent($t['percent_done'])?>%</strong><?=progress($t['percent_done'])?></div></article><?php endforeach;?></div><?php endforeach;?></div>
 <details open><summary>Detalhamento completo de tarefas e datas (<?=count($all)?>)</summary><div style="overflow-x:auto"><table class="pex-table"><thead><tr><th>Projeto</th><th>Tarefa / entrega</th><th>Responsável</th><th>Início previsto</th><th>Fim previsto</th><th>Status GLPI</th><th>%</th><th>Prazo</th></tr></thead><tbody><?php foreach($all as $t):?><tr><td><a class="pex-task-link" href="/front/project.form.php?id=<?=(int)$t['_project_id']?>" target="_blank" rel="noopener"><?=pex($projects[(int)$t['_project_id']]['name']??'')?></a></td><td><a class="pex-task-link" href="/front/projecttask.form.php?id=<?=(int)$t['id']?>" target="_blank" rel="noopener"><?=pex($t['name'])?></a></td><td><?=pex($t['owner'])?></td><td><?=pdate($t['plan_start_date'])?></td><td><?=pdate($t['plan_end_date'])?></td><td><?=pex($t['state_name']?:'Não definida')?></td><td><?=ppercent($t['percent_done'])?>%</td><td><?=pdue($t)?'<span class="pex-overdue">Atrasada</span>':'—'?></td></tr><?php endforeach;?></tbody></table></div></details>
 <?php endif;?></section></div></details><?php endforeach;?>
 <p class="pex-small">Fonte: projetos, tarefas, estados e equipes registrados no GLPI. O percentual de cada projeto é o valor oficial cadastrado no GLPI; não é calculado como média de tarefas. A categorização visual do Kanban utiliza o percentual de cada tarefa. Projetos sem permissão não são exibidos. Não são criados nem alterados registros.</p>
</div>
<script>
(function(){
 'use strict';
 const fronts=[...document.querySelectorAll('.pex-group')];
 const projectNodes=()=>[...document.querySelectorAll('.pex-project')];
 const setAll=(groups,projects)=>{fronts.forEach(d=>d.open=groups);projectNodes().forEach(d=>d.open=projects);};
 document.getElementById('pex-macro')?.addEventListener('click',()=>setAll(false,false));
 document.getElementById('pex-expandgroups')?.addEventListener('click',()=>setAll(true,false));
 document.getElementById('pex-micro')?.addEventListener('click',()=>{setAll(true,true); document.querySelectorAll('.pex-section details:not(.pex-project)').forEach(d=>d.open=true);});
 const search=document.getElementById('pex-search');
 function applySearch(){
  const q=(search.value||'').trim().toLocaleLowerCase('pt-BR');
  document.querySelectorAll('.pex-project').forEach(p=>{
   const summary=p.querySelector('summary')?.innerText.toLocaleLowerCase('pt-BR')||'';
   const rows=[...p.querySelectorAll('.pex-task-row')];
   const projectMatch=summary.includes(q);
   const rowMatch=rows.some(r=>r.innerText.toLocaleLowerCase('pt-BR').includes(q));
   p.hidden=!!q&&!projectMatch&&!rowMatch;
   rows.forEach(r=>r.hidden=!!q&&!projectMatch&&!r.innerText.toLocaleLowerCase('pt-BR').includes(q));
   if(q&&!p.hidden){p.open=true;p.closest('.pex-group').open=true;}
  });
 }
 search?.addEventListener('input',applySearch);
 document.getElementById('pex-clear')?.addEventListener('click',()=>{search.value='';applySearch();search.focus();});
 let previous=[];
 window.addEventListener('beforeprint',()=>{previous=[...document.querySelectorAll('.pex details')].map(d=>[d,d.open]);document.querySelectorAll('.pex details').forEach(d=>d.open=true);});
 window.addEventListener('afterprint',()=>{previous.forEach(([d,v])=>d.open=v);});
})();
</script>
<?php Html::footer(); ?>
