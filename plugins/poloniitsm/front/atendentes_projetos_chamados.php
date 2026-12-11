<?php
/** Poloni ITSM - Projetos x Chamados por atendente (leitura). */
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/inc/includes.php';
global $DB;
if (!Session::haveRight('ticket', READ)) {
    Html::displayRightError();
    exit;
}
function pcEscape($x): string { return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function pcRead(string $sql): array {
    global $DB;
    $res = $DB->doQuery($sql);
    if (!$res) throw new RuntimeException('Erro ao consultar relatório.');
    $rows=[];
    while ($r=$DB->fetchAssoc($res)) $rows[]=$r;
    return $rows;
}
function pcDate(string $s, string $default): string {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
    return ($d && $d->format('Y-m-d')===$s) ? $s : $default;
}
function pcName(array $r, string $prefix=''): string {
    $n=trim((string)($r[$prefix.'firstname']??'').' '.(string)($r[$prefix.'realname']??''));
    return $n!=='' ? $n : ((string)($r[$prefix.'name']??'') ?: 'Usuário #'.($r['users_id']??'0'));
}
$inicio=pcDate((string)($_GET['inicio']??date('Y-m-01')),date('Y-m-01'));
$fim=pcDate((string)($_GET['fim']??date('Y-m-d')),date('Y-m-d'));
$tec=max(0,(int)($_GET['atendente']??0));
$tipo=in_array((string)($_GET['tipo']??'todos'),['todos','projetos','chamados'],true) ? (string)($_GET['tipo']??'todos') : 'todos';
$detalhe=max(0,(int)($_GET['detalhe']??0));
// POLONI_PIZZA_TAREFAS_V1: alternancia e detalhamento por projeto.
$visaoGrafico=in_array((string)($_GET['visao_grafico']??'projetos'),['projetos','tarefas'],true)
    ? (string)($_GET['visao_grafico']??'projetos') : 'projetos';
$projetoDetalhe=max(0,(int)($_GET['projeto']??0));
$eids=array_values(array_unique(array_filter(array_map('intval',Session::getActiveEntities()),static fn($v)=>$v>=0)));
$people=[]; $tickets=[]; $projects=[]; $allowed=[]; $tasksByProject=[]; $error=null;
$projectRights=Session::haveRightsOr(Project::$rightname,[Project::READALL,Project::READMY]);
try {
    if (new DateTimeImmutable($inicio)>new DateTimeImmutable($fim)) throw new RuntimeException('Data inicial posterior à final.');
    if ($eids) {
        $ids=implode(',',$eids);
        $start=$DB->escape($inicio.' 00:00:00');
        $end=$DB->escape((new DateTimeImmutable($fim))->modify('+1 day')->format('Y-m-d 00:00:00'));
        $rows=pcRead("SELECT DISTINCT t.id,t.status,t.name AS titulo,a.users_id,u.name,u.firstname,u.realname
            FROM glpi_tickets t INNER JOIN glpi_tickets_users a ON a.tickets_id=t.id AND a.type=2
            LEFT JOIN glpi_users u ON u.id=a.users_id
            WHERE t.is_deleted=0 AND t.entities_id IN ($ids)
              AND t.date >= '$start' AND t.date < '$end'
            ORDER BY t.id LIMIT 20001");
        if(count($rows)>20000) throw new RuntimeException('Mais de 20.000 atribuições; reduza o período.');
        $ticketObj=new Ticket();
        foreach($rows as $r) {
            $tid=(int)$r['id'];$uid=(int)$r['users_id'];
            if($uid<=0 || !$ticketObj->can($tid,READ)) continue;
            $people[$uid]=pcName($r);
            $tickets[$uid][$tid]=['id'=>$tid,'name'=>(string)$r['titulo'],'status'=>(int)$r['status']];
        }
        if($projectRights) {
            $rows=pcRead("SELECT p.id,p.name AS projeto,p.projects_id,p.users_id,p.entities_id,
                   u.name,u.firstname,u.realname
                   FROM glpi_projects p LEFT JOIN glpi_users u ON u.id=p.users_id
                   WHERE p.is_deleted=0 AND p.entities_id IN ($ids) ORDER BY p.id LIMIT 501");
            if(count($rows)>500) throw new RuntimeException('Mais de 500 projetos; limite de segurança.');
            $prObj=new Project();$allowed=[];
            foreach($rows as $r) {
                $pid=(int)$r['id'];$uid=(int)$r['users_id'];
                if(!$prObj->getFromDB($pid) || !$prObj->canViewItem()) continue;
                $allowed[$pid]=['id'=>$pid,'name'=>(string)$r['projeto'],'projects_id'=>(int)$r['projects_id']];
                if($uid>0) { $people[$uid]=pcName($r);$projects[$uid][$pid]=$allowed[$pid]; }
            }
            if($allowed) {
                $projectIds=implode(',',array_keys($allowed));
                $links=pcRead("SELECT pt.projects_id,pt.items_id AS users_id,
                          u.name,u.firstname,u.realname FROM glpi_projectteams pt
                          JOIN glpi_users u ON pt.itemtype='User' AND u.id=pt.items_id
                          WHERE pt.projects_id IN ($projectIds)");
                $links2=pcRead("SELECT DISTINCT t.projects_id,t.users_id,u.name,u.firstname,u.realname
                         FROM glpi_projecttasks t LEFT JOIN glpi_users u ON u.id=t.users_id
                         WHERE t.is_deleted=0 AND t.projects_id IN ($projectIds) AND t.users_id>0");
                $links3=pcRead("SELECT DISTINCT t.projects_id,tt.items_id AS users_id,u.name,u.firstname,u.realname
                         FROM glpi_projecttaskteams tt
                         JOIN glpi_projecttasks t ON t.id=tt.projecttasks_id AND t.is_deleted=0
                         JOIN glpi_users u ON u.id=tt.items_id
                         WHERE tt.itemtype='User' AND t.projects_id IN ($projectIds)");
                foreach(array_merge($links,$links2,$links3) as $r) {
                    $pid=(int)$r['projects_id'];$uid=(int)$r['users_id'];
                    if($uid<=0 || !isset($allowed[$pid])) continue;
                    $people[$uid]=pcName($r);
                    $projects[$uid][$pid]=$allowed[$pid];
                }
                // Carrega somente tarefas de projetos que o usuario pode visualizar.
                // Cada ID aparece uma unica vez por projeto, independentemente dos integrantes.
                $taskRows=pcRead("SELECT t.id,t.projects_id,t.projecttasks_id,t.name,t.users_id,
                                   t.percent_done,t.projectstates_id
                            FROM glpi_projecttasks t
                            WHERE t.is_deleted=0 AND t.projects_id IN ($projectIds)
                            ORDER BY t.projects_id,t.id LIMIT 3001");
                if(count($taskRows)>3000) throw new RuntimeException('Mais de 3000 tarefas; refine a consulta.');
                $taskObj=new ProjectTask();
                foreach($taskRows as $task) {
                    $tid=(int)$task['id'];$pid=(int)$task['projects_id'];
                    if(!isset($allowed[$pid])) continue;
                    if(!$taskObj->getFromDB($tid) || !$taskObj->canViewItem()) continue;
                    $tasksByProject[$pid][$tid]=[
                        'id'=>$tid, 'projects_id'=>$pid,
                        'parent'=>(int)$task['projecttasks_id'],
                        'name'=>(string)$task['name'],
                        'percent'=>(int)$task['percent_done']
                    ];
                }
            }
        }
    }
} catch(Throwable $e) { error_log('Poloni consolidado: '.$e->getMessage());$error='Falha no relatório. Confira período ou logs do GLPI.'; }
// Lista de pessoas com participacao visivel em projeto ou chamado.
$ids=array_unique(array_merge(array_keys($people),array_keys($tickets),array_keys($projects)));
$rows=[];
foreach($ids as $uid) {
    $uid=(int)$uid;$nTickets=count($tickets[$uid]??[]);$nProjects=count($projects[$uid]??[]);
    $nTasks=0;
    foreach(array_keys($projects[$uid]??[]) as $projectId) {
        $nTasks+=count($tasksByProject[(int)$projectId]??[]);
    }
    if($tec && $tec!==$uid) continue;
    $rows[$uid]=['id'=>$uid,'name'=>$people[$uid]??('Usuário #'.$uid),'tickets'=>$nTickets,'projects'=>$nProjects,'tasks'=>$nTasks];
}
uasort($rows,static fn($a,$b)=>($b['tickets']+$b['projects']<=>$a['tickets']+$a['projects']) ?: strcasecmp($a['name'],$b['name']));
$mkUrl=static function(int $id,string $kind,int $project=0) use ($inicio,$fim,$tec,$visaoGrafico): string {
    return '?'.http_build_query([
        'inicio'=>$inicio,'fim'=>$fim,'atendente'=>$tec,
        'detalhe'=>$id,'tipo'=>$kind,'visao_grafico'=>$visaoGrafico,
        'projeto'=>$project
    ],'','&',PHP_QUERY_RFC3986).'#poloni-analitico';
};
Html::header('Projetos x Chamados por Atendente',$_SERVER['PHP_SELF'],'helpdesk','Ticket');
echo '<div class="container-fluid my-4"><h2>Projetos x Chamados por Atendente</h2>';
echo '<p class="text-muted">Chamados por data de abertura. Projetos ativos e cadastrados (sem filtro de data). Um projeto compartilhado pode aparecer para mais de uma pessoa.</p>';
if($error) echo '<div class="alert alert-danger">'.pcEscape($error).'</div>';
echo '<form method="get" class="card card-body mb-4"><input type="hidden" name="visao_grafico" value="'.pcEscape($visaoGrafico).'"><div class="row g-2 align-items-end">';
echo '<div class="col-md-3"><label class="form-label">Início (chamados)</label><input type="date" class="form-control" name="inicio" value="'.pcEscape($inicio).'"></div>';
echo '<div class="col-md-3"><label class="form-label">Fim (chamados)</label><input type="date" class="form-control" name="fim" value="'.pcEscape($fim).'"></div>';
echo '<div class="col-md-4"><label class="form-label">Atendente</label><select class="form-select" name="atendente"><option value="0">Todos</option>';
foreach($people as $uid=>$name) echo '<option value="'.(int)$uid.'"'.($tec===(int)$uid?' selected':'').'>'.pcEscape($name).'</option>';
echo '</select></div><div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Filtrar</button></div></div></form>';
$sumP=array_sum(array_column($rows,'projects'));$sumT=array_sum(array_column($rows,'tickets'));$sumTasks=array_sum(array_column($rows,'tasks'));
echo '<div class="row g-3 mb-4">';
foreach([['Atendentes',count($rows)],['Projetos vinculados',$sumP],['Tarefas nos projetos',$sumTasks],['Chamados atribuídos',$sumT]] as [$label,$n]) echo '<div class="col-6 col-md-3"><div class="card card-body"><small class="text-muted">'.pcEscape($label).'</small><div class="fs-2 fw-bold">'.(int)$n.'</div></div></div>';
echo '</div>';
// Pizza SVG: alterna Projetos x Tarefas, com fatias clicaveis por atendente.
// Tarefas = todas as tarefas visiveis de todos os projetos vinculados ao atendente;
// projeto compartilhado aparece na contagem de cada participante (nao e total unico da empresa).
$colors=['#e7ae37','#4572c4','#45a078','#e17865','#956ac8','#3fa7bd','#ba7c48','#648b9a'];
$metric=$visaoGrafico==='tarefas'?'tasks':'projects';
$metricLabel=$visaoGrafico==='tarefas'?'Tarefas':'Projetos';
$chart=array_filter($rows,static fn($r)=>(int)$r[$metric]>0);
$sum=array_sum(array_column($chart,$metric));
$graphUrl=static function(string $view) use ($inicio,$fim,$tec): string {
    return '?'.http_build_query([
        'inicio'=>$inicio,'fim'=>$fim,'atendente'=>$tec,'visao_grafico'=>$view
    ],'','&',PHP_QUERY_RFC3986).'#poloni-pizza';
};
echo '<div class="row g-4 mb-4"><div class="col-xl-5"><div id="poloni-pizza" class="card h-100">';
echo '<div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><strong>'.pcEscape($metricLabel).' por atendente</strong>';
echo '<div class="btn-group btn-group-sm" role="group" aria-label="Indicador do grafico">';
echo '<a class="btn '.($visaoGrafico==='projetos'?'btn-primary':'btn-outline-primary').'" href="'.pcEscape($graphUrl('projetos')).'">Projetos</a>';
echo '<a class="btn '.($visaoGrafico==='tarefas'?'btn-primary':'btn-outline-primary').'" href="'.pcEscape($graphUrl('tarefas')).'">Tarefas</a>';
echo '</div></div><div class="card-body">';
if($sum>0) {
    echo '<svg viewBox="0 0 300 300" style="display:block;width:min(100%,290px);margin:0 auto 16px" role="img" aria-label="'.pcEscape($metricLabel).' por atendente">';
    $start=-90.;$n=0;
    foreach($chart as $r) {
        $amount=(int)$r[$metric];
        $angle=360.*$amount/$sum;
        $color=$colors[$n%count($colors)];
        $to=pcEscape($mkUrl((int)$r['id'],'projetos'));
        echo '<a href="'.$to.'"><title>'.pcEscape($r['name'].': '.$amount.' '.mb_strtolower($metricLabel)).'</title>';
        if($angle>=359.999) echo '<circle cx="150" cy="150" r="125" fill="'.$color.'"/>';
        else {
            $rad1=deg2rad($start);$rad2=deg2rad($start+$angle);
            $path=sprintf('M150,150 L%.4f,%.4f A125,125 0 %d,1 %.4f,%.4f Z',150+125*cos($rad1),150+125*sin($rad1),$angle>180?1:0,150+125*cos($rad2),150+125*sin($rad2));
            echo '<path d="'.$path.'" fill="'.$color.'" stroke="white" stroke-width="1"/>';
        }
        echo '</a>';
        $start+=$angle;$n++;
    }
    echo '</svg><p class="text-center mb-3"><strong>Total: '.(int)$sum.' '.pcEscape(mb_strtolower($metricLabel)).' (soma por atendente)</strong></p>';
    echo '<div class="d-flex flex-column gap-2">';$n=0;
    foreach($chart as $r) {
        $amount=(int)$r[$metric];
        echo '<a href="'.pcEscape($mkUrl((int)$r['id'],'projetos')).'" class="text-decoration-none d-flex justify-content-between gap-2"><span><span style="display:inline-block;width:12px;height:12px;background:'.$colors[$n%count($colors)].';border-radius:3px;margin-right:8px"></span>'.pcEscape($r['name']).'</span><strong>'.$amount.'</strong></a>';$n++;
    }
    echo '</div>';
} else echo '<p class="text-muted">Nenhum '.pcEscape(mb_strtolower($metricLabel)).' encontrado para os atendentes selecionados.</p>';
echo '<p class="text-muted small mt-3 mb-0">Clique numa fatia ou no nome para abrir os projetos e as tarefas daquele atendente. Projetos compartilhados sao contabilizados para cada participante.</p>';
echo '</div></div></div>';echo '<div class="col-xl-7"><div class="card h-100"><div class="card-header"><strong>Chamados x Projetos por atendente</strong></div><div class="card-body">';
foreach($rows as $r) {
    $max=max(1,...array_merge(array_column($rows,'tickets'),array_column($rows,'projects')));
    echo '<div class="mb-3"><strong>'.pcEscape($r['name']).'</strong><div class="d-flex gap-2 align-items-center"><small style="width:70px">Chamados</small><a href="'.pcEscape($mkUrl($r['id'],'chamados')).'" title="Ver chamados" style="height:14px;display:block;background:#4472c4;width:'.max(1,round(100*$r['tickets']/$max)).'%;max-width:65%"></a><span>'.(int)$r['tickets'].'</span></div>';
    echo '<div class="d-flex gap-2 align-items-center"><small style="width:70px">Projetos</small><a href="'.pcEscape($mkUrl($r['id'],'projetos')).'" title="Ver projetos" style="height:14px;display:block;background:#e7ae37;width:'.max(1,round(100*$r['projects']/$max)).'%;max-width:65%"></a><span>'.(int)$r['projects'].'</span></div>';
    echo '<div class="d-flex gap-2 align-items-center"><small style="width:70px">Tarefas</small><a href="'.pcEscape($mkUrl($r['id'],'projetos')).'" title="Ver tarefas dos projetos" style="height:14px;display:block;background:#45a078;width:'.max(1,round(100*$r['tasks']/max(1,max(array_column($rows,'tasks'))))).'%;max-width:65%"></a><span>'.(int)$r['tasks'].'</span></div></div>';
}
echo '</div></div></div></div>';
echo '<div class="card mb-4"><div class="card-header"><strong>Indicadores por atendente</strong></div><div class="table-responsive"><table class="table table-striped mb-0"><thead><tr><th>Atendente</th><th>Projetos</th><th>Tarefas nos projetos</th><th>Chamados</th><th>Total de atribuições (projetos + chamados)</th></tr></thead><tbody>';
foreach($rows as $r) echo '<tr><td>'.pcEscape($r['name']).'</td><td><a href="'.pcEscape($mkUrl($r['id'],'projetos')).'">'.$r['projects'].'</a></td><td><a href="'.pcEscape($mkUrl($r['id'],'projetos')).'">'.$r['tasks'].'</a></td><td><a href="'.pcEscape($mkUrl($r['id'],'chamados')).'">'.$r['tickets'].'</a></td><td>'.($r['projects']+$r['tickets']).'</td></tr>';
echo '</tbody></table></div></div>';
if($detalhe && isset($rows[$detalhe])) {
    $r=$rows[$detalhe];echo '<div id="poloni-analitico" class="card mb-4"><div class="card-header"><strong>Analítico: '.pcEscape($r['name']).'</strong></div><div class="card-body">';
    if($tipo==='projetos'||$tipo==='todos') {
        // POLONI_CONSOLIDADO_HIERARQUIA_V2: hierarquia pai/filho com ancestrais visiveis.
        // Contagens permanecem apenas dos projetos diretamente vinculados ao atendente.
        $linkedProjects = $projects[$detalhe] ?? [];
        $taskTotal=0;
        foreach(array_keys($linkedProjects) as $linkedPid) $taskTotal+=count($tasksByProject[(int)$linkedPid]??[]);
        echo '<p class="mb-2"><strong>'.count($linkedProjects).' projetos vinculados</strong> &nbsp; | &nbsp; <strong>'.$taskTotal.' tarefas</strong> em todos esses projetos.</p>';
        if ($projetoDetalhe > 0 && !isset($linkedProjects[$projetoDetalhe])) {
            echo '<div class="alert alert-warning">Projeto nao vinculado ao atendente ou sem permissao de visualizacao.</div>';
        }
        if ($projetoDetalhe > 0 && isset($linkedProjects[$projetoDetalhe])) {
            $selectedProject=$linkedProjects[$projetoDetalhe];
            echo '<div class="card mb-3"><div class="card-header d-flex justify-content-between gap-2"><strong>Tarefas de #'.$projetoDetalhe.' — '.pcEscape($selectedProject['name']).'</strong>';
            echo '<a href="'.pcEscape($mkUrl($detalhe,'projetos')).'" class="btn btn-sm btn-outline-secondary">Todas as tarefas</a></div><div class="card-body">';
            $selectedTasks=$tasksByProject[$projetoDetalhe]??[];
            echo '<p>'.count($selectedTasks).' tarefa(s) visiveis nesse projeto.</p>';
            if ($selectedTasks) {
                echo '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>ID</th><th>Tarefa</th><th>Progresso</th></tr></thead><tbody>';
                foreach ($selectedTasks as $task) {
                    echo '<tr><td>#'.(int)$task['id'].'</td><td>'.pcEscape($task['name']).'</td><td>'.(int)$task['percent'].'%</td></tr>';
                }
                echo '</tbody></table></div>';
            }
            echo '</div></div>';
        } elseif ($projetoDetalhe === 0 && $linkedProjects) {
            echo '<details class="mb-3"><summary class="btn btn-sm btn-outline-primary">Ver todas as '.$taskTotal.' tarefas de todos os projetos</summary>';
            echo '<div class="table-responsive mt-2" style="max-height:420px;overflow:auto"><table class="table table-sm"><thead><tr><th>Projeto</th><th>Tarefa</th><th>Progresso</th></tr></thead><tbody>';
            foreach ($linkedProjects as $linkedPid=>$linkedProject) {
                foreach (($tasksByProject[(int)$linkedPid]??[]) as $task) {
                    echo '<tr><td><a href="'.pcEscape($mkUrl($detalhe,'projetos',(int)$linkedPid)).'">'.pcEscape($linkedProject['name']).'</a></td><td>'.pcEscape($task['name']).'</td><td>'.(int)$task['percent'].'%</td></tr>';
                }
            }
            echo '</tbody></table></div></details>';
        }
        $treeProjects = $linkedProjects;
        foreach ($linkedProjects as $linkedId => $linkedProject) {
            $cursor = (int)($allowed[(int)$linkedId]['projects_id'] ?? 0);
            $seen = [(int)$linkedId => true];
            while ($cursor > 0 && isset($allowed[$cursor]) && !isset($seen[$cursor])) {
                $seen[$cursor] = true;
                $treeProjects[$cursor] = $allowed[$cursor];
                $cursor = (int)($allowed[$cursor]['projects_id'] ?? 0);
            }
        }
        $treeChildren = [];
        $treeRoots = [];
        foreach ($treeProjects as $nodeId => $node) {
            $nodeId = (int)$nodeId;
            $parentId = (int)($allowed[$nodeId]['projects_id'] ?? 0);
            if ($parentId > 0 && $parentId !== $nodeId && isset($treeProjects[$parentId])) {
                $treeChildren[$parentId][] = $nodeId;
            } else {
                $treeRoots[] = $nodeId;
            }
        }
        $sortProjects = static function(array &$ids) use ($treeProjects): void {
            usort($ids, static fn(int $a, int $b): int =>
                strnatcasecmp((string)($treeProjects[$a]['name'] ?? ''), (string)($treeProjects[$b]['name'] ?? ''))
                ?: ($a <=> $b));
        };
        $sortProjects($treeRoots);
        foreach ($treeChildren as &$childIds) $sortProjects($childIds);
        unset($childIds);
        echo '<h4>Projetos — estrutura pai &rarr; filho</h4>';
        echo '<p class="small text-muted">Projetos ancestrais sem atribuição direta aparecem apenas para contextualizar a hierarquia e não entram na contagem do atendente. Clique nos grupos para expandir ou recolher.</p>';
        if (!$linkedProjects) {
            echo '<p class="text-muted">Nenhum projeto associado a este atendente.</p>';
        } else {
            echo '<div class="rounded border p-2 mb-3" style="max-height:680px;overflow:auto">';
            $visitedProjects = [];
            $drawProject = static function(int $id, int $depth) use (&$drawProject, &$visitedProjects, $treeProjects, $treeChildren, $linkedProjects, $tasksByProject, $mkUrl, $detalhe): void {
                if (isset($visitedProjects[$id]) || $depth > 40) return;
                $visitedProjects[$id] = true;
                $project = $treeProjects[$id] ?? null;
                if (!$project) return;
                $children = $treeChildren[$id] ?? [];
                $direct = isset($linkedProjects[$id]);
                $link = '/front/project.form.php?id=' . $id;
                $title = '<a target="_blank" rel="noopener" href="'.pcEscape($link).'">'.pcEscape($project['name']).'</a>';
                $taskCount=count($tasksByProject[$id]??[]);
                $detailLink=$direct
                    ? ' <a class="btn btn-sm btn-outline-primary ms-2" href="'.pcEscape($mkUrl($detalhe,'projetos',$id)).'">'.$taskCount.' tarefa(s) · ver</a>'
                    : '';
                $badge = $direct
                    ? '<span class="badge bg-success ms-2">Vinculado</span>'
                    : '<span class="badge bg-secondary ms-2">Projeto pai (contexto)</span>';
                if ($children) {
                    echo '<details class="mb-2"'.($depth < 1 ? ' open' : '').'>';
                    echo '<summary class="py-2 px-2 rounded" style="cursor:pointer;background:var(--tblr-bg-surface-secondary,rgba(127,127,127,.08))">';
                    echo '<strong>'.($depth === 0 ? 'P' : 'S').'</strong> &nbsp; #'.$id.' — '.$title.$badge.$detailLink.' <span class="small text-muted">('.count($children).' filho(s))</span>';
                    echo '</summary><div class="ms-3 ps-3 mt-2" style="border-left:2px solid #9aa5b1">';
                    foreach ($children as $childId) $drawProject($childId, $depth + 1);
                    echo '</div></details>';
                } else {
                    echo '<div class="py-2 px-2 mb-1">'.($depth ? '&#8627; ' : '&#128193; ').'#'.$id.' — '.$title.$badge.$detailLink.'</div>';
                }
            };
            foreach ($treeRoots as $rootId) $drawProject($rootId, 0);
            // Exibe registros com ciclos de parentalidade sem entrar em loop.
            foreach (array_keys($treeProjects) as $nodeId) $drawProject((int)$nodeId, 0);
            echo '</div>';
        }
    }
    if($tipo==='chamados'||$tipo==='todos') {
        echo '<h4>Chamados</h4><div class="table-responsive"><table class="table table-sm"><thead><tr><th>ID</th><th>Chamado</th><th>Situação</th></tr></thead><tbody>';
        foreach(($tickets[$detalhe]??[]) as $t) echo '<tr><td>#'.$t['id'].'</td><td><a target="_blank" rel="noopener" href="/front/ticket.form.php?id='.$t['id'].'">'.pcEscape($t['name']).'</a></td><td>'.(int)$t['status'].'</td></tr>';
        echo '</tbody></table></div>';
    }
    echo '</div></div>';
}
echo '</div>';
echo '<script>'; readfile(dirname(__DIR__) . '/js/poloni_pdf_export.js'); echo '</script>'; // poloni-pdf-inline-v2
Html::footer();
