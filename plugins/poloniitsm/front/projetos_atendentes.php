<?php
/** Poloni ITSM - painel de projetos (somente leitura) */
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/inc/includes.php';
global $DB;

// GLPI 12: os direitos de projetos não usam apenas o bit genérico READ.
if (!Session::haveRightsOr(Project::$rightname, [Project::READALL, Project::READMY])) {
    Html::displayRightError();
    exit;
}

function prEsc($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function prDate($date): string {
    if (!$date) return 'Não informado';
    try { return (new DateTimeImmutable((string) $date))->format('d/m/Y'); }
    catch (Throwable $e) { return 'Não informado'; }
}
function prQuery($sql): array {
    global $DB;
    $res = $DB->doQuery($sql);
    if ($res === false) throw new RuntimeException('Falha na consulta de dados de projetos.');
    $rows = [];
    while ($r = $DB->fetchAssoc($res)) $rows[] = $r;
    return $rows;
}
function prName($row, string $prefix): string {
    $name = trim((string) ($row[$prefix . '_firstname'] ?? '') . ' ' . (string) ($row[$prefix . '_realname'] ?? ''));
    return $name !== '' ? $name : ((string) ($row[$prefix . '_login'] ?? '') ?: 'Não informado');
}

$selectedProject = max(0, (int) ($_GET['projeto'] ?? 0));
$selectedPerson = max(-1, (int) ($_GET['pessoa'] ?? -1));
$selectedState = max(-1, (int) ($_GET['estado'] ?? -1));
$groupBy = ($_GET['agrupar'] ?? 'responsavel') === 'estado' ? 'estado' : 'responsavel';
$onlyOverdue = ($_GET['atrasados'] ?? '') === '1';
$entities = array_values(array_unique(array_map('intval', Session::getActiveEntities())));
$entities = array_values(array_filter($entities, static fn ($id) => $id >= 0));
$projects = []; $tasks = []; $persons = []; $states = []; $peopleByProject = []; $groupsByProject = [];
$error = null;

try {
    if ($entities) {
        $entityList = implode(',', $entities);
        $records = prQuery("SELECT p.id, p.name, p.projects_id, p.users_id, p.projectstates_id, p.percent_done, p.auto_percent_done,
                 p.plan_start_date, p.plan_end_date, p.entities_id, s.name AS state_name,
                 u.name AS owner_login, u.firstname AS owner_firstname, u.realname AS owner_realname
            FROM glpi_projects p
            LEFT JOIN glpi_projectstates s ON s.id=p.projectstates_id
            LEFT JOIN glpi_users u ON u.id=p.users_id
            WHERE p.is_deleted=0 AND p.entities_id IN ($entityList)
            ORDER BY p.id DESC LIMIT 501");
        if (count($records) > 500) throw new RuntimeException('Mais de 500 projetos; a consulta foi limitada por segurança.');
        $object = new Project();
        foreach ($records as $r) {
            $id = (int) $r['id'];
            if (!$object->getFromDB($id) || !$object->canViewItem()) continue;
            $owner = (int) $r['users_id'];
            $r['owner'] = $owner ? prName($r, 'owner') : 'Sem responsável';
            $r['tasks'] = [];
            $r['members'] = [];
            $r['groups'] = [];
            $projects[$id] = $r;
            $states[(int) $r['projectstates_id']] = (string) ($r['state_name'] ?: 'Sem estado');
            $persons[$owner] = (string) $r['owner'];
            if ($owner) $peopleByProject[$id][$owner] = $r['owner'];
        }
        if ($projects) {
            $ids = implode(',', array_keys($projects));
            $taskRows = prQuery("SELECT t.id, t.projects_id, t.projecttasks_id, t.name, t.users_id, t.percent_done, t.projectstates_id,
                    t.plan_start_date, t.plan_end_date, s.name AS state_name,
                    u.name AS task_login, u.firstname AS task_firstname, u.realname AS task_realname
                    FROM glpi_projecttasks t
                    LEFT JOIN glpi_projectstates s ON s.id=t.projectstates_id
                    LEFT JOIN glpi_users u ON u.id=t.users_id
                    WHERE t.is_deleted=0 AND t.projects_id IN ($ids)
                    ORDER BY t.projects_id,t.id LIMIT 3001");
            if (count($taskRows) > 3000) throw new RuntimeException('Mais de 3000 tarefas; ajuste o intervalo de consulta.');
            $taskObject = new ProjectTask();
            foreach ($taskRows as $r) {
                $id = (int) $r['id'];
                if (!$taskObject->getFromDB($id) || !$taskObject->canViewItem()) continue;
                $pid = (int) $r['projects_id'];
                $tasks[$id] = $r;
                $projects[$pid]['tasks'][$id] = $r;
                $uid = (int) $r['users_id'];
                if ($uid) {
                    $name = prName($r, 'task');
                    $persons[$uid] = $name;
                    $peopleByProject[$pid][$uid] = $name;
                }
            }
            // The project team table uses itemtype/items_id, not a users_id field.
            $teamRows = prQuery("SELECT pt.projects_id, pt.itemtype, pt.items_id,
                       u.name AS person_login, u.firstname AS person_firstname, u.realname AS person_realname,
                       g.name AS group_name
                    FROM glpi_projectteams pt
                    LEFT JOIN glpi_users u ON pt.itemtype='User' AND u.id=pt.items_id
                    LEFT JOIN glpi_groups g ON pt.itemtype='Group' AND g.id=pt.items_id
                    WHERE pt.projects_id IN ($ids)");
            foreach ($teamRows as $r) {
                $pid=(int)$r['projects_id'];
                if ($r['itemtype']==='User') {
                    $uid=(int)$r['items_id']; $name=prName($r,'person');
                    $persons[$uid]=$name; $peopleByProject[$pid][$uid]=$name;
                } elseif ($r['itemtype']==='Group') {
                    $groupsByProject[$pid][(int)$r['items_id']] = (string)($r['group_name'] ?: 'Grupo #'.$r['items_id']);
                }
            }
            if ($tasks) {
                $tids=implode(',',array_keys($tasks));
                $ttRows=prQuery("SELECT tt.projecttasks_id, tt.itemtype, tt.items_id,
                         u.name AS person_login, u.firstname AS person_firstname, u.realname AS person_realname,
                         g.name AS group_name
                      FROM glpi_projecttaskteams tt
                      LEFT JOIN glpi_users u ON tt.itemtype='User' AND u.id=tt.items_id
                      LEFT JOIN glpi_groups g ON tt.itemtype='Group' AND g.id=tt.items_id
                      WHERE tt.projecttasks_id IN ($tids)");
                foreach ($ttRows as $r) {
                    $tid=(int)$r['projecttasks_id'];
                    $pid=(int)$tasks[$tid]['projects_id'];
                    if ($r['itemtype']==='User') {
                        $uid=(int)$r['items_id']; $name=prName($r,'person');
                        $persons[$uid]=$name; $peopleByProject[$pid][$uid]=$name;
                    } elseif ($r['itemtype']==='Group') {
                        $groupsByProject[$pid][(int)$r['items_id']] = (string)($r['group_name'] ?: 'Grupo #'.$r['items_id']);
                    }
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('Poloni projetos dashboard: ' . $e->getMessage());
    $error = 'Não foi possível carregar o relatório. Verifique o log do GLPI.';
    $projects = [];
}

asort($persons, SORT_NATURAL | SORT_FLAG_CASE);
asort($states, SORT_NATURAL | SORT_FLAG_CASE);
$filtered = [];
foreach ($projects as $pid => $p) {
    $owner = (int)$p['users_id'];
    $memberIds = array_keys($peopleByProject[$pid] ?? []);
    if ($selectedPerson !== -1 && !in_array($selectedPerson, $memberIds, true) && $selectedPerson !== $owner) continue;
    if ($selectedState !== -1 && $selectedState !== (int)$p['projectstates_id']) continue;
    if ($onlyOverdue && (empty($p['plan_end_date']) || strtotime((string)$p['plan_end_date']) >= time() || (int)$p['percent_done'] >= 100)) continue;
    $filtered[$pid] = $p;
}
$totProjects=count($filtered); $totTasks=0; $doneTasks=0; $runningProjects=0;
$chart=[];
foreach ($filtered as $p) {
    $pid=(int)$p['id'];
    $totTasks += count($p['tasks']);
    foreach ($p['tasks'] as $t) if ((int)$t['percent_done'] === 100) $doneTasks++;
    if ((int)$p['percent_done'] > 0 && (int)$p['percent_done'] < 100) $runningProjects++;
    $label=$groupBy==='estado' ? ((string)($p['state_name'] ?: 'Sem estado')) : (string)$p['owner'];
    $chart[$label]=($chart[$label] ?? 0)+1;
}
arsort($chart);
$url = '/plugins/poloniitsm/front/projetos_atendentes.php';
$params=['pessoa'=>$selectedPerson,'estado'=>$selectedState,'agrupar'=>$groupBy,'atrasados'=>$onlyOverdue?'1':'0'];
Html::header('Projetos por atendente', $_SERVER['PHP_SELF'], 'tools', 'Project');
echo '<div class="container-fluid my-4">';
echo '<h2>Gestão de Projetos por Atendente</h2><p class="text-muted">Transportes Poloni | Poloni ITSM — visão somente de leitura</p>';
if ($error) echo '<div class="alert alert-danger">'.prEsc($error).'</div>';
echo '<form method="get" class="card card-body mb-3"><div class="row g-3 align-items-end">';
echo '<div class="col-md-3"><label class="form-label">Responsável ou integrante</label><select class="form-select" name="pessoa">';
echo '<option value="-1">Todas as pessoas</option>';
foreach ($persons as $uid=>$name) echo '<option value="'.(int)$uid.'"'.($selectedPerson===(int)$uid?' selected':'').'>'.prEsc($name).'</option>';
echo '</select></div><div class="col-md-3"><label class="form-label">Situação</label><select class="form-select" name="estado">';
echo '<option value="-1">Todas as situações</option>';
foreach ($states as $sid=>$name) echo '<option value="'.(int)$sid.'"'.($selectedState===(int)$sid?' selected':'').'>'.prEsc($name).'</option>';
echo '</select></div><div class="col-md-3"><label class="form-label">Agrupar gráfico por</label><select class="form-select" name="agrupar">';
echo '<option value="responsavel"'.($groupBy==='responsavel'?' selected':'').'>Responsável</option>';
echo '<option value="estado"'.($groupBy==='estado'?' selected':'').'>Situação</option>';
echo '</select></div><div class="col-md-2"><label class="form-label"><input type="checkbox" name="atrasados" value="1"'.($onlyOverdue?' checked':'').'> Só atrasados</label></div>';
echo '<div class="col-md-1"><button class="btn btn-primary w-100" type="submit">Filtrar</button></div></div></form>';
echo '<div class="row g-3 mb-3">';
foreach ([['Projetos',$totProjects],['Projetos com andamento 1–99%',$runningProjects],['Tarefas',$totTasks],['Tarefas 100%',$doneTasks]] as [$title,$value]) {
    echo '<div class="col-6 col-xl-3"><div class="card card-body"><small class="text-muted">'.prEsc($title).'</small><div class="fs-2 fw-bold">'.(int)$value.'</div></div></div>';
}
echo '</div>';
echo '<div class="card mb-4"><div class="card-header"><strong>Projetos por '.($groupBy==='estado'?'situação':'responsável').'</strong></div><div class="card-body">';
$peak=max([1, ...array_values($chart)]);
foreach ($chart as $label=>$count) {
    $pct=round(100*$count/$peak,1);
    echo '<div class="mb-2"><div class="d-flex justify-content-between"><span>'.prEsc($label).'</span><strong>'.(int)$count.'</strong></div>';
    echo '<div class="progress" style="height:14px"><div class="progress-bar" style="width:'.$pct.'%;background:#efb443"></div></div></div>';
}
if (!$chart) echo '<div class="text-muted">Nenhum projeto encontrado.</div>';
echo '</div></div>';
// POLONI_HIERARQUIA_PROJETOS_V1
// Hierarquia real: projects.projects_id e projecttasks.projecttasks_id.
// Dependencias reais: somente vinculos registrados em projecttasklinks.
$prAnteriores = [];
$prPosteriores = [];
if ($tasks) {
    try {
        $prTables = prQuery("SHOW TABLES LIKE 'glpi_projecttasklinks'");
        if ($prTables) {
            $prCols = prQuery('SHOW COLUMNS FROM glpi_projecttasklinks');
            $prNames = array_column($prCols, 'Field');
            if (count(array_intersect(
                ['projecttasks_id_source','projecttasks_id_target','type'],
                $prNames
            )) === 3) {
                $prTaskIds = implode(',', array_map('intval', array_keys($tasks)));
                $prLinks = prQuery("SELECT projecttasks_id_source AS origem,
                       projecttasks_id_target AS destino, type
                     FROM glpi_projecttasklinks
                     WHERE projecttasks_id_source IN ($prTaskIds)
                       AND projecttasks_id_target IN ($prTaskIds)");
                foreach ($prLinks as $prL) {
                    $prFrom = (int)$prL['origem'];
                    $prTo = (int)$prL['destino'];
                    // A verificacao de acesso a ambas as tarefas ocorreu antes.
                    if (!isset($tasks[$prFrom], $tasks[$prTo])) continue;
                    $prPosteriores[$prFrom][$prTo] = true;
                    $prAnteriores[$prTo][$prFrom] = true;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('Poloni hierarquia: relacionamentos indisponiveis: ' . $e->getMessage());
    }
}

/** Retorna nos na ordem pai -> filhos; referencias ocultas nao sao reveladas. */
function prTreeOrder(array $records, string $parentField): array {
    $children = [];
    $roots = [];
    foreach ($records as $id => $record) {
        $parent = (int)($record[$parentField] ?? 0);
        if ($parent > 0 && $parent !== (int)$id && isset($records[$parent])) {
            $children[$parent][] = (int)$id;
        } else {
            $roots[] = (int)$id;
        }
    }
    $ordered = [];
    $seen = [];
    $visit = function (int $id, int $level) use (&$visit, &$ordered, &$seen, $records, $children): void {
        if (isset($seen[$id]) || !isset($records[$id])) return;
        $seen[$id] = true;
        $ordered[] = ['id'=>$id, 'level'=>min(15,$level), 'data'=>$records[$id]];
        foreach (($children[$id] ?? []) as $child) $visit($child, $level+1);
    };
    foreach ($roots as $id) $visit($id, 0);
    // Evita perda de registros caso haja referencias circulares/inconsistentes.
    foreach (array_keys($records) as $id) $visit((int)$id, 0);
    return $ordered;
}
$prProjetosHierarquia = prTreeOrder($filtered, 'projects_id');
// FIM_POLONI_HIERARQUIA_PROJETOS_V1

echo '<div class="card"><div class="card-header"><strong>Projetos — hierarquia pai &gt; filho; clique para expandir</strong></div><div class="card-body">';
echo '<p class="small text-muted">Projetos filhos aparecem dentro do projeto pai. As tarefas tambem seguem a hierarquia cadastrada. As setas de sequencia so aparecem para vinculos de dependencia registrados no GLPI.</p>';
$prOpenLevels = 0;
foreach ($prProjetosHierarquia as $prNode) {
    $pid = $prNode['id'];
    $p = $prNode['data'];
    $prNivel = $prNode['level'];
    while ($prOpenLevels > $prNivel) {
        echo '</details>';
        $prOpenLevels--;
    }
    $projectPct=max(0,min(100,(int)$p['percent_done']));
    $items=$p['tasks']; $done=count(array_filter($items,static fn($t)=>(int)$t['percent_done']===100));
    $average=$items ? round(array_sum(array_map(static fn($t)=>(int)$t['percent_done'],$items))/count($items),1) : null;
    $members=$peopleByProject[$pid] ?? []; $grps=$groupsByProject[$pid] ?? [];
    $projectLink='/front/project.form.php?id='.$pid;
    echo '<details class="border rounded mb-3 p-3" style="border-left:3px solid #d0a13b!important"'.($selectedProject===$pid?' open':'').'>';
    $prOpenLevels++;
    if ($prNivel > 0) echo '<div class="small text-muted mb-2">↳ Subprojeto · nível '.(int)$prNivel.'</div>';
    echo '<summary style="cursor:pointer"><strong>'.prEsc($p['name']).'</strong> <span class="text-muted">— '.prEsc($p['owner']).' · '.prEsc($p['state_name'] ?: 'Sem estado').'</span>';
    echo '<span class="float-end fw-bold">'.$projectPct.'%</span></summary>';
    echo '<div class="progress my-3" style="height:12px"><div class="progress-bar" style="width:'.$projectPct.'%;background:#efb443"></div></div>';
    echo '<div class="row g-3 mb-3">';
    foreach ([['Andamento oficial',$projectPct.'%'],['Tarefas',count($items)],['Concluídas',$done],['Média de tarefas',$average===null?'Sem tarefas':$average.'%'],['Integrantes identificados',count($members)],['Equipes/grupos',count($grps)]] as [$key,$value]) {
        echo '<div class="col-6 col-lg-2"><div class="bg-light border rounded p-2"><small>'.prEsc($key).'</small><div class="fw-bold">'.prEsc($value).'</div></div></div>';
    }
    echo '</div><p><strong>Equipe: </strong>'.($members?prEsc(implode(', ', $members)):'Sem integrantes individuais cadastrados').'</p>';
    if ($grps) echo '<p><strong>Grupos vinculados: </strong>'.prEsc(implode(', ', $grps)).' (não incluídos na contagem de pessoas)</p>';
    echo '<p><strong>Previsto:</strong> '.prDate($p['plan_start_date']).' até '.prDate($p['plan_end_date']);
    echo ' | <a href="'.prEsc($projectLink).'" target="_blank" rel="noopener">Abrir projeto no GLPI</a></p>';
    echo '<div class="table-responsive"><table class="table table-striped table-hover"><thead><tr>';
    echo '<th>Tarefa</th><th>Responsável</th><th>Situação</th><th>Andamento</th><th>Prazo</th></tr></thead><tbody>';
    $prTarefasHierarquia = prTreeOrder($items, 'projecttasks_id');
    foreach ($prTarefasHierarquia as $prTNode) {
        $t = $prTNode['data'];
        $prTLevel = $prTNode['level'];
        $prTId = (int)$t['id'];
        $prTIndent = min(180, $prTLevel * 22);
        $prAntes = array_keys($prAnteriores[$prTId] ?? []);
        $prDepois = array_keys($prPosteriores[$prTId] ?? []);
        echo '<tr><td><div style="padding-left:'.$prTIndent.'px">';
        echo ($prTLevel ? '↳ ' : '').'<strong>'.prEsc($t['name']).'</strong> <small class="text-muted">#'.$prTId.'</small>';
        if ($prAntes) echo '<div class="small text-muted">← Recebe sequência de: '.prEsc(implode(', ', array_map(static fn($id)=>'#'.$id, $prAntes))).'</div>';
        if ($prDepois) echo '<div class="small text-muted">→ Precede: '.prEsc(implode(', ', array_map(static fn($id)=>'#'.$id, $prDepois))).'</div>';
        echo '</div></td>';
        echo '<td>'.prEsc((int)$t['users_id']?prName($t,'task'):'Não informado').'</td>';
        echo '<td>'.prEsc($t['state_name'] ?: 'Sem estado').'</td><td>'.max(0,min(100,(int)$t['percent_done'])).'%</td>';
        echo '<td>'.prDate($t['plan_end_date']).'</td></tr>';
    }
    if (!$items) echo '<tr><td colspan="5" class="text-muted">Nenhuma tarefa visível neste projeto.</td></tr>';
    echo '</tbody></table></div>';
}
while ($prOpenLevels > 0) {
    echo '</details>';
    $prOpenLevels--;
}
if (!$filtered) echo '<p class="text-muted">Nenhum projeto disponível para estes filtros.</p>';
echo '</div></div><p class="text-muted small mt-3">Os percentuais oficiais vêm dos campos de projetos. A média de tarefas é uma métrica separada, sem ponderação por duração. Somente projetos/tarefas autorizados no GLPI são exibidos.</p>';
echo '</div>';


// POLONI_PROJETOS_GRAFICOS_V3
// Utiliza somente projetos e tarefas visiveis ao usuario e filtrados no relatorio.
$prV3Responsaveis = [];
$prV3Filhos = [];
$prV3Tarefas = [];
foreach ($filtered as $prV3Id => $prV3Projeto) {
    $prV3Responsavel = trim((string)($prV3Projeto['owner'] ?? ''));
    if ($prV3Responsavel === '') $prV3Responsavel = 'Sem responsável';
    $prV3Responsaveis[$prV3Responsavel] = ($prV3Responsaveis[$prV3Responsavel] ?? 0) + 1;
    $prV3Tarefas[(int)$prV3Id] = [
        'nome' => (string)$prV3Projeto['name'],
        'total' => count($prV3Projeto['tasks'] ?? []),
    ];
    $prV3Pai = (int)($prV3Projeto['projects_id'] ?? 0);
    if ($prV3Pai > 0 && $prV3Pai !== (int)$prV3Id && isset($filtered[$prV3Pai])) {
        $prV3Filhos[$prV3Pai] = ($prV3Filhos[$prV3Pai] ?? 0) + 1;
    }
}
arsort($prV3Responsaveis, SORT_NUMERIC);
uasort($prV3Tarefas, static function ($a, $b) {
    return ($b['total'] <=> $a['total']) ?: strnatcasecmp($a['nome'], $b['nome']);
});
arsort($prV3Filhos, SORT_NUMERIC);
$prV3Cores = ['#efb443', '#497db5', '#48a381', '#df7566', '#906bb2', '#4c9fb1', '#b38b56', '#7891a8', '#a8b758', '#d18fa3'];
$prV3Total = array_sum($prV3Responsaveis);

echo '<div class="container-fluid my-4" id="poloni-graficos-projetos-v3">';
echo '<h3 class="mb-3">Indicadores gráficos de projetos</h3>';
echo '<p class="small text-muted">Os três gráficos respeitam os filtros do relatório. Subprojetos são contados no nível direto de seu projeto pai; tarefas são vinculadas ao seu próprio projeto, sem duplicidade.</p>';
echo '<div class="row g-4">';

// 1. PIZZA: quantidade de projetos por responsavel.
echo '<div class="col-12 col-xl-4"><div class="card h-100"><div class="card-header"><strong>Projetos por responsável</strong></div><div class="card-body">';
if ($prV3Total > 0) {
    $prV3Fatias = [];
    $prV3Inicio = 0.0;
    $prV3Legenda = [];
    $prV3I = 0;
    foreach ($prV3Responsaveis as $prV3Nome => $prV3Qtd) {
        $prV3Fim = $prV3Inicio + (100.0 * $prV3Qtd / $prV3Total);
        $prV3Cor = $prV3Cores[$prV3I % count($prV3Cores)];
        $prV3Fatias[] = sprintf('%s %.5f%% %.5f%%', $prV3Cor, $prV3Inicio, $prV3Fim);
        $prV3Legenda[] = [$prV3Nome, $prV3Qtd, $prV3Cor];
        $prV3Inicio = $prV3Fim;
        $prV3I++;
    }
    echo '<div role="img" aria-label="Gráfico de pizza: projetos por responsável" style="width:min(100%,260px);aspect-ratio:1;border-radius:50%;margin:8px auto 24px;background:conic-gradient('.implode(', ', $prV3Fatias).')"></div>';
    foreach ($prV3Legenda as [$prV3Nome, $prV3Qtd, $prV3Cor]) {
        echo '<div class="d-flex align-items-start gap-2 mb-2">';
        echo '<span style="width:13px;min-width:13px;height:13px;border-radius:3px;margin-top:3px;background:'.$prV3Cor.'"></span>';
        echo '<span class="small flex-grow-1">'.prEsc($prV3Nome).'</span>';
        echo '<strong class="small">'.(int)$prV3Qtd.'</strong></div>';
    }
} else {
    echo '<p class="text-muted">Nenhum projeto disponível.</p>';
}
echo '</div></div></div>';

// 2. BARRAS: quantidade de subprojetos diretos por projeto pai.
echo '<div class="col-12 col-xl-4"><div class="card h-100"><div class="card-header"><strong>Projetos filhos por projeto pai</strong></div><div class="card-body">';
if ($prV3Filhos) {
    $prV3Max = max(1, max($prV3Filhos));
    foreach ($prV3Filhos as $prV3Pai => $prV3Qtd) {
        $prV3Nome = (string)($filtered[$prV3Pai]['name'] ?? 'Projeto #'.$prV3Pai);
        $prV3Largura = number_format(100.0 * $prV3Qtd / $prV3Max, 3, '.', '');
        echo '<div class="mb-3"><div class="d-flex justify-content-between gap-2">';
        echo '<a class="small" href="/front/project.form.php?id='.(int)$prV3Pai.'" target="_blank" rel="noopener">'.prEsc($prV3Nome).'</a>';
        echo '<strong>'.(int)$prV3Qtd.'</strong></div>';
        echo '<div class="progress" style="height:16px"><div class="progress-bar" style="background:#497db5;width:'.$prV3Largura.'%"></div></div></div>';
    }
} else {
    echo '<p class="text-muted">Nenhum vínculo direto entre projetos pai e filhos foi encontrado entre os projetos visíveis com os filtros atuais.</p>';
}
echo '</div></div></div>';

// 3. BARRAS: quantidade de tarefas por projeto.
echo '<div class="col-12 col-xl-4"><div class="card h-100"><div class="card-header"><strong>Tarefas por projeto</strong></div><div class="card-body">';
if ($prV3Tarefas) {
    $prV3Max = max(1, max(array_column($prV3Tarefas, 'total')));
    foreach ($prV3Tarefas as $prV3Id => $prV3Item) {
        $prV3Qtd = (int)$prV3Item['total'];
        $prV3Largura = number_format(100.0 * $prV3Qtd / $prV3Max, 3, '.', '');
        echo '<div class="mb-3"><div class="d-flex justify-content-between gap-2">';
        echo '<a class="small" href="/front/project.form.php?id='.(int)$prV3Id.'" target="_blank" rel="noopener">'.prEsc($prV3Item['nome']).'</a>';
        echo '<strong>'.$prV3Qtd.'</strong></div>';
        echo '<div class="progress" style="height:16px"><div class="progress-bar" style="background:#48a381;width:'.$prV3Largura.'%"></div></div></div>';
    }
} else {
    echo '<p class="text-muted">Nenhuma tarefa ou projeto visível.</p>';
}
echo '</div></div></div>';
echo '</div></div>';
// FIM_POLONI_PROJETOS_GRAFICOS_V3

// POLONI_PROJETOS_ANALITICO_V4 - graficos clicaveis e lista analitica.
$prGrafico = in_array((string)($_GET['grafico']??''), ['responsavel','filhos','tarefas'],true) ? (string)$_GET['grafico'] : '';
$prGraficoAlvo = (int)($_GET['alvo']??-1);
$prChartOwners=[];$prChartChildren=[];$prChartTasks=[];
foreach($filtered as $pid=>$p) {
    $owner=(int)$p['users_id'];
    if(!isset($prChartOwners[$owner])) $prChartOwners[$owner]=['nome'=>$p['owner'],'qtd'=>0,'ids'=>[]];
    $prChartOwners[$owner]['qtd']++;$prChartOwners[$owner]['ids'][]=(int)$pid;
    $n=count($p['tasks']);
    if($n>0) $prChartTasks[(int)$pid]=['nome'=>(string)$p['name'],'qtd'=>$n];
    $parent=(int)($p['projects_id']??0);
    if($parent>0 && isset($filtered[$parent])) {
        if(!isset($prChartChildren[$parent])) $prChartChildren[$parent]=['nome'=>(string)$filtered[$parent]['name'],'qtd'=>0];
        $prChartChildren[$parent]['qtd']++;
    }
}
$prBase=['pessoa'=>$selectedPerson,'estado'=>$selectedState,'agrupar'=>$groupBy,'atrasados'=>$onlyOverdue?'1':'0'];
$prUrl=static function(string $type,int $id) use ($prBase): string {
    return '?'.http_build_query(array_merge($prBase,['grafico'=>$type,'alvo'=>$id]),'','&',PHP_QUERY_RFC3986).'#poloni-projetos-analitico';
};
$prPieColors=['#edb23e','#4675c7','#47a17e','#db7d68','#9273be','#37a8b8','#9a8e6a','#b372a0'];
echo '<section class="mt-4" id="poloni-graficos-interativos"><h3>Gráficos interativos — clique para detalhar</h3>';
echo '<div class="row g-3"><div class="col-xl-4"><div class="card h-100"><div class="card-header">Projetos por responsável</div><div class="card-body">';
$total=array_sum(array_column($prChartOwners,'qtd'));
if($total>0) {
    echo '<svg viewBox="0 0 300 300" style="display:block;width:min(100%,275px);margin:auto" role="img" aria-label="Projetos por responsável">';
    $angleStart=-90.;$colorIndex=0;
    foreach($prChartOwners as $id=>$g) {
        $a=360*$g['qtd']/$total;$color=$prPieColors[$colorIndex%count($prPieColors)];
        echo '<a href="'.prEsc($prUrl('responsavel',(int)$id)).'"><title>'.prEsc($g['nome'].' '.$g['qtd']).'</title>';
        if($a>=359.999) echo '<circle cx="150" cy="150" r="125" fill="'.$color.'"/>';
        else {
            $x1=150+125*cos(deg2rad($angleStart));$y1=150+125*sin(deg2rad($angleStart));
            $x2=150+125*cos(deg2rad($angleStart+$a));$y2=150+125*sin(deg2rad($angleStart+$a));
            $path=sprintf('M150 150 L%.5f %.5f A125 125 0 %d 1 %.5f %.5f Z',$x1,$y1,$a>180?1:0,$x2,$y2);
            echo '<path d="'.$path.'" fill="'.$color.'" stroke="white" stroke-width="1"/>';
        }
        echo '</a>';$angleStart+=$a;$colorIndex++;
    }
    echo '</svg>';
    $i=0;
    foreach($prChartOwners as $id=>$g) {echo '<div class="small d-flex justify-content-between gap-2 mt-2"><a href="'.prEsc($prUrl('responsavel',(int)$id)).'">'.prEsc($g['nome']).'</a><strong>'.$g['qtd'].'</strong></div>';$i++;}
} else echo '<p class="text-muted">Sem projetos</p>';
echo '</div></div></div>';
foreach([['filhos','Subprojetos diretos por projeto pai',$prChartChildren],['tarefas','Tarefas por projeto',$prChartTasks]] as [$type,$title,$groups]) {
    echo '<div class="col-xl-4"><div class="card h-100"><div class="card-header">'.prEsc($title).'</div><div class="card-body">';
    uasort($groups,static fn($a,$b)=>$b['qtd']<=>$a['qtd']);
    $peak=max(1,...array_column($groups,'qtd'));
    foreach($groups as $pid=>$g) {
        echo '<div class="mb-3 small"><div class="d-flex justify-content-between"><a href="'.prEsc($prUrl($type,(int)$pid)).'">'.prEsc($g['nome']).'</a><strong>'.(int)$g['qtd'].'</strong></div>';
        echo '<a href="'.prEsc($prUrl($type,(int)$pid)).'" title="Ver registros" class="d-block rounded" style="background:#e7edf4;height:18px"><span class="d-block rounded" style="width:'.round(100*$g['qtd']/$peak,3).'%;height:18px;background:'.($type==='filhos'?'#47a17e':'#4675c7').'"></span></a></div>';
    }
    if(!$groups) echo '<p class="text-muted">Nenhum registro para os filtros.</p>';
    echo '</div></div></div>';
}
echo '</div>';
if($prGrafico!=='' && $prGraficoAlvo>=0) {
    echo '<div class="card mt-3" id="poloni-projetos-analitico"><div class="card-header"><strong>Detalhamento analítico</strong></div><div class="card-body">';
    $selectedProjects=[];$selectedTasks=[];
    if($prGrafico==='responsavel') {
        foreach($filtered as $pid=>$p) if((int)$p['users_id']===$prGraficoAlvo) $selectedProjects[$pid]=$p;
    } elseif($prGrafico==='filhos' && isset($filtered[$prGraficoAlvo])) {
        foreach($filtered as $pid=>$p) if((int)($p['projects_id']??0)===$prGraficoAlvo) $selectedProjects[$pid]=$p;
    } elseif($prGrafico==='tarefas' && isset($filtered[$prGraficoAlvo])) {
        $selectedTasks=$filtered[$prGraficoAlvo]['tasks'];
    }
    if($selectedProjects) {
        echo '<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Projeto</th><th>Responsável</th><th>Situação</th><th>Progresso</th></tr></thead><tbody>';
        foreach($selectedProjects as $pid=>$p) echo '<tr><td><a target="_blank" rel="noopener" href="/front/project.form.php?id='.(int)$pid.'">'.prEsc($p['name']).'</a></td><td>'.prEsc($p['owner']).'</td><td>'.prEsc($p['state_name']??'').'</td><td>'.(int)$p['percent_done'].'%</td></tr>';
        echo '</tbody></table></div>';
    } elseif($selectedTasks) {
        echo '<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Tarefa</th><th>Responsável</th><th>Progresso</th></tr></thead><tbody>';
        foreach($selectedTasks as $t) echo '<tr><td>'.prEsc($t['name']).' (#'.(int)$t['id'].')</td><td>'.prEsc((int)$t['users_id']?prName($t,'task'):'Não informado').'</td><td>'.(int)$t['percent_done'].'%</td></tr>';
        echo '</tbody></table></div>';
    } else echo '<p class="text-muted">Nenhum registro acessível para esta seleção.</p>';
    echo '</div></div>';
}
echo '</section>';
// FIM_POLONI_PROJETOS_ANALITICO_V4

echo '<script>'; readfile(dirname(__DIR__) . '/js/poloni_pdf_export.js'); echo '</script>'; // poloni-pdf-inline-v2
Html::footer();
