<?php
// GLPI 12: inicializacao feita pelo kernel.
global $DB;
function ce($x) {return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function stop403($msg='Acesso não autorizado') {http_response_code(403);exit(ce($msg));}
$id=(int)($_GET['task_id']??$_POST['task_id']??0);
$t=new \ProjectTask();
if ($id<=0 || !$t->getFromDB($id) || (int)$t->fields['is_deleted']!==0) {http_response_code(404);exit('Tarefa indisponível');}
if (!$t->canViewItem()) stop403();
$canEdit=$t->can($id, UPDATE);
// Lock by GLPI business state, and also by 100% to protect historic/completed items.
$projectId=(int)($t->fields['projects_id'] ?? 0);
$project=new \Project();
if ($projectId<=0 || !$project->getFromDB($projectId) || (int)($project->fields['is_deleted'] ?? 0)!==0) {
    http_response_code(404);exit('Projeto não encontrado.');
}
function checklistStateFinished($stateId) {
    global $DB;
    $stateId=(int)$stateId;
    if ($stateId<=0) return false;
    $r=$DB->doQuery('SELECT is_finished FROM glpi_projectstates WHERE id='.$stateId.' LIMIT 1');
    $row=$r?$DB->fetchAssoc($r):false;
    // Unknown status: do not guess completion.
    return $row && (int)$row['is_finished']===1;
}
$taskFinished=checklistStateFinished($t->fields['projectstates_id'] ?? 0);
$projectFinished=checklistStateFinished($project->fields['projectstates_id'] ?? 0);
$canEditChecklist=$canEdit && !$taskFinished && !$projectFinished;
$table='glpi_plugin_polonichecklist_items';
if (!$DB->tableExists($table)) {http_response_code(503);exit('Instale/ative o plugin Poloni Checklist.');}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!$canEditChecklist) stop403('Checklist bloqueado: tarefa ou projeto finalizado, ou sem permissão de edição.');
    $action=(string)($_POST['action']??'');
    $changed=false;
    if ($action==='add') {
        $name=trim((string)($_POST['name']??''));
        if ($name==='' || mb_strlen($name)>255) {http_response_code(400);exit('Informe descrição de até 255 caracteres.');}
        $maxResult=$DB->doQuery('SELECT COALESCE(MAX(sort_order),0) AS mx FROM `'.$table.'` WHERE projecttasks_id='.$id);
        $max=(int)($DB->fetchAssoc($maxResult)['mx']??0);
        if (!$DB->insert($table,['projecttasks_id'=>$id,'name'=>$name,'sort_order'=>$max+1,'is_done'=>0])) {
            http_response_code(500);exit('Erro ao criar item.');
        }
        $changed=true;
    } elseif ($action==='toggle') {
        $itemId=(int)($_POST['item_id']??0);
        $res=$DB->doQuery('SELECT id,is_done FROM `'.$table.'` WHERE id='.$itemId.' AND projecttasks_id='.$id.' LIMIT 1');
        $entry=$res?$DB->fetchAssoc($res):false;
        if (!$entry) {http_response_code(404);exit('Item não localizado nesta tarefa.');}
        $done=(int)$entry['is_done']===1?0:1;
        if (!$DB->update($table,[
            'is_done'=>$done,'users_id_done'=>$done?(int)\Session::getLoginUserID():0,
            'date_done'=>$done?date('Y-m-d H:i:s'):null,
        ],['id'=>$itemId,'projecttasks_id'=>$id])) {http_response_code(500);exit('Erro ao atualizar item.');}
        $changed=true;
    } elseif ($action==='remove') {
        $itemId=(int)($_POST['item_id']??0);
        $res=$DB->doQuery('SELECT id FROM `'.$table.'` WHERE id='.$itemId.' AND projecttasks_id='.$id.' LIMIT 1');
        if (!$res || !$DB->fetchAssoc($res)) {http_response_code(404);exit('Item não encontrado.');}
        if (!$DB->delete($table,['id'=>$itemId,'projecttasks_id'=>$id])) {http_response_code(500);exit('Falha ao excluir item.');}
        $changed=true;
    } else {http_response_code(400);exit('Ação inválida.');}
    if ($changed) {
        $res=$DB->doQuery('SELECT COUNT(*) AS total,COALESCE(SUM(is_done),0) AS done FROM `'.$table.'` WHERE projecttasks_id='.$id);
        $row=$DB->fetchAssoc($res);$total=(int)$row['total'];$done=(int)$row['done'];
        $oldPercent=(int)$t->fields['percent_done'];
        $auto=(int)($t->fields['auto_percent_done']??0);
        // Use GLPI's object API: update task only when its native auto-percent isn't active.
        if (!$auto) {
            $pct=$total ? (int)round(100*$done/$total) : 0;
            if ($pct!==$oldPercent && !$t->update(['id'=>$id,'percent_done'=>$pct])) {
                http_response_code(500);exit('Checklist salvo, mas falhou ao atualizar o percentual da tarefa.');
            }
        }
        // Project total: average of root tasks, including historical 100% tasks.
        // Do not overwrite projects with native automatic calculation or projects closed.
        // Updates from GLPI can change state automatically; reload before deciding.
        $project->getFromDB($projectId);
        if ((int)($project->fields['auto_percent_done']??0)===0
            && !checklistStateFinished($project->fields['projectstates_id'] ?? 0)
            && (int)($project->fields['percent_done'] ?? 0)<100) {
            $sql='SELECT ROUND(AVG(percent_done)) AS pct FROM glpi_projecttasks WHERE '
                .'projects_id='.$projectId.' AND is_deleted=0 '
                .'AND (projecttasks_id IS NULL OR projecttasks_id=0)';
            $r=$DB->doQuery($sql);$agg=$r?$DB->fetchAssoc($r):false;
            if ($agg && $agg['pct']!==null) {
                $newProjectPct=(int)$agg['pct'];
                if ($newProjectPct!==(int)$project->fields['percent_done']
                    && !$project->update(['id'=>$projectId,'percent_done'=>$newProjectPct])) {
                    http_response_code(500);exit('Checklist e tarefa salvos, mas falhou ao atualizar o projeto.');
                }
            }
        }
    }
    header('Location: checklist.php?task_id='.$id, true, 303);exit;
}
$rows=[];
$result=$DB->doQuery('SELECT id,name,is_done,users_id_done,date_done FROM `'.$table.'` WHERE projecttasks_id='.$id.' ORDER BY sort_order,id');
while ($result && ($row=$DB->fetchAssoc($result))) {$rows[]=$row;}
$total=count($rows);$done=count(array_filter($rows,fn($r)=>(int)$r['is_done']===1));
$pct=$total?(int)round(100*$done/$total):0;
$locked=$taskFinished || $projectFinished;
$auto=(int)($t->fields['auto_percent_done']??0)===1;
$csrf=\Session::getNewCSRFToken();
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>
body{font:14px system-ui,sans-serif;color:#24364b;margin:10px;background:transparent}.wrap{max-width:950px;margin:auto}.summary{display:flex;justify-content:space-between;gap:12px;align-items:center}.muted{color:#637488;font-size:12px}.progress{height:11px;background:#e7edf3;border-radius:9px;overflow:hidden;margin:10px 0 18px}.progress b{height:100%;display:block;background:#228c6c}.item{display:flex;gap:11px;align-items:center;padding:12px 8px;border-bottom:1px solid #e2e7ed}.item form{margin:0}.item button.check{cursor:pointer;border:1px solid #aebcca;border-radius:7px;background:white;padding:3px 9px;font-size:20px;min-width:35px}.item .done{color:#17835f;font-weight:700}.item small{color:#65758a}.item .label{flex:1}.add{display:flex;gap:8px;margin-top:14px}.add input{flex:1;padding:9px;border:1px solid #bec9d4;border-radius:7px}.add button,.remove{cursor:pointer;border:1px solid #b9c6d1;border-radius:7px;background:#fff;padding:6px 11px}.add button{color:white;background:#206e8b}.hint{padding:10px;background:#f2f6fa;border-radius:7px;margin-top:12px}
</style></head><body><div class="wrap">
<div class="summary"><div><b>Checklist de execução</b><div class="muted"><?= $total ?> itens cadastrados · <?= $done ?> concluídos</div></div><b><?= $pct ?>%</b></div>
<div class="progress"><b style="width:<?= $pct ?>%"></b></div>
<?php foreach ($rows as $r): ?>
<div class="item">
<form method="post"><input type="hidden" name="_glpi_csrf_token" value="<?=ce($csrf)?>"><input type="hidden" name="task_id" value="<?=$id?>"><input type="hidden" name="item_id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="toggle"><button class="check" aria-label="Alternar conclusão" title="Marcar ou desmarcar" <?= $canEditChecklist?'':'disabled' ?>><?=(int)$r['is_done']?'✓':'□'?></button></form>
<div class="label <?=(int)$r['is_done']?'done':''?>"><?=ce($r['name'])?><?php if ($r['date_done']):?><div><small>Marcado em <?=ce($r['date_done'])?></small></div><?php endif;?></div>
<?php if($canEditChecklist):?><form method="post" onsubmit="return confirm('Remover este item?')"><input type="hidden" name="_glpi_csrf_token" value="<?=ce($csrf)?>"><input type="hidden" name="task_id" value="<?=$id?>"><input type="hidden" name="item_id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="remove"><button class="remove" title="Excluir">Excluir</button></form><?php endif;?></div>
<?php endforeach; ?>
<?php if (!$rows):?><p class="muted">Nenhum item ainda. Adicione seu primeiro passo de execução.</p><?php endif;?>
<?php if($canEditChecklist):?><form class="add" method="post"><input type="hidden" name="_glpi_csrf_token" value="<?=ce($csrf)?>"><input type="hidden" name="task_id" value="<?=$id?>"><input type="hidden" name="action" value="add"><input name="name" maxlength="255" required placeholder="Descreva o próximo passo..." aria-label="Novo item"><button type="submit">Adicionar item</button></form><?php endif;?>
<?php if($locked):?><p class="hint">Checklist somente para tarefas e projetos em andamento. Esta tarefa ou seu projeto está concluído/finalizado; itens existentes permanecem disponíveis apenas para consulta.</p><?php elseif($auto):?><p class="hint">Cálculo automático nativo da tarefa ativo. Os itens podem ser marcados, mas o progresso da tarefa seguirá o cálculo nativo das subtarefas do GLPI.</p><?php else:?><p class="hint">Cada marcação atualiza o percentual da tarefa e o projeto em modo manual. Atualize a página principal do GLPI para visualizar os novos percentuais.</p><?php endif;?></div></body></html>
