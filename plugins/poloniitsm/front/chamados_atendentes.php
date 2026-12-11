<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/inc/includes.php';

global $DB;

Session::checkRight('ticket', READ);

function poloniEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function poloniDate(string $value, string $fallback): string
{
    $dt = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $dt && $dt->format('Y-m-d') === $value
        ? $value
        : $fallback;
}

$today = date('Y-m-d');

$inicio = poloniDate(
    (string) ($_GET['inicio'] ?? date('Y-m-01')),
    date('Y-m-01')
);

$fim = poloniDate(
    (string) ($_GET['fim'] ?? $today),
    $today
);

$atendenteFiltro = max(
    0,
    (int) ($_GET['atendente'] ?? 0)
);

$categoriaFiltro = max(
    -1,
    (int) ($_GET['categoria'] ?? -1)
);

$erro = null;
$registros = [];
$tecnicos = [];
$categorias = [];
$resumo = array_fill_keys(
    [1, 2, 3, 4, 5, 6],
    0
);

$chamadosUnicos = [];

$di = new DateTimeImmutable($inicio);
$df = new DateTimeImmutable($fim);

if ($di > $df) {
    $erro = 'A data inicial deve ser anterior à final.';
} elseif ($di->diff($df)->days > 366) {
    $erro = 'Selecione um período de até 366 dias.';
}

$entidades = array_values(array_unique(
    array_filter(
        array_map(
            'intval',
            Session::getActiveEntities()
        ),
        static fn ($id) => $id >= 0
    )
));

if (!$entidades) {
    $erro = 'Nenhuma entidade disponível para consulta.';
}

if ($erro === null) {
    $inicioSql = $DB->escape($inicio . ' 00:00:00');
    $fimExclusivo = $df->modify('+1 day')
        ->format('Y-m-d 00:00:00');
    $fimSql = $DB->escape($fimExclusivo);

    $idsEntidades = implode(',', $entidades);

    $sql = "
        SELECT
            t.id AS chamado_id,
            t.name AS chamado_titulo,
            t.date AS data_abertura,
            t.status,
            t.itilcategories_id AS categoria_id,
            COALESCE(
                NULLIF(c.completename, ''),
                'Sem categoria'
            ) AS categoria_nome,
            a.users_id AS tecnico_id,
            u.name AS tecnico_login,
            u.firstname AS tecnico_primeiro,
            u.realname AS tecnico_sobrenome
        FROM glpi_tickets t
        LEFT JOIN (
            SELECT DISTINCT tickets_id, users_id
            FROM glpi_tickets_users
            WHERE type = 2
        ) a ON a.tickets_id = t.id
        LEFT JOIN glpi_users u
            ON u.id = a.users_id
        LEFT JOIN glpi_itilcategories c
            ON c.id = t.itilcategories_id
        WHERE t.is_deleted = 0
          AND t.entities_id IN ($idsEntidades)
          AND t.date >= '$inicioSql'
          AND t.date < '$fimSql'
        ORDER BY t.id, a.users_id
        LIMIT 20001
    ";

    $result = $DB->doQuery($sql);

    if ($result === false) {
        $erro = 'Não foi possível consultar os chamados.';
    } else {
        $ticket = new Ticket();
        $visibilidade = [];
        $linhas = [];

        while ($r = $DB->fetchAssoc($result)) {
            $linhas[] = $r;

            if (count($linhas) > 20000) {
                $erro = 'O período excedeu o limite de processamento. Reduza as datas.';
                $linhas = [];
                break;
            }
        }

        foreach ($linhas as $r) {
            $id = (int) $r['chamado_id'];

            if (!array_key_exists($id, $visibilidade)) {
                $visibilidade[$id] = $ticket->can($id, READ);
            }

            if (!$visibilidade[$id]) {
                continue;
            }

            $tecnicoId = (int) ($r['tecnico_id'] ?? 0);
            $categoriaId = (int) ($r['categoria_id'] ?? 0);

            $nome = trim(
                (string) ($r['tecnico_primeiro'] ?? '') . ' ' .
                (string) ($r['tecnico_sobrenome'] ?? '')
            );

            if ($nome === '') {
                $nome = (string) ($r['tecnico_login'] ?? '');
            }

            if ($nome === '') {
                $nome = $tecnicoId === 0
                    ? 'Sem atendente'
                    : 'Usuário #' . $tecnicoId;
            }

            $categoriaNome = (string) $r['categoria_nome'];

            $tecnicos[$tecnicoId] = $nome;
            $categorias[$categoriaId] = $categoriaNome;

            $registros[] = [
                'id' => $id,
                'tecnico_id' => $tecnicoId,
                'tecnico' => $nome,
                'categoria_id' => $categoriaId,
                'categoria' => $categoriaNome,
                'status' => (int) $r['status'],
                'titulo' => (string) ($r['chamado_titulo'] ?? ''),
                'data_abertura' => (string) ($r['data_abertura'] ?? ''),
            ];
        }
    }
}

asort($tecnicos, SORT_NATURAL | SORT_FLAG_CASE);
asort($categorias, SORT_NATURAL | SORT_FLAG_CASE);

$grupos = [];
$totaisCategorias = [];

foreach ($registros as $r) {
    if ($atendenteFiltro !== 0
        && $r['tecnico_id'] !== $atendenteFiltro) {
        continue;
    }

    if ($categoriaFiltro !== -1
        && $r['categoria_id'] !== $categoriaFiltro) {
        continue;
    }

    $status = $r['status'];

    if ($status < 1 || $status > 6) {
        continue;
    }

    $chamadosUnicos[$r['id']] = true;
    $resumo[$status]++;

    $chave = $r['tecnico_id'] . ':' . $r['categoria_id'];

    if (!isset($grupos[$chave])) {
        $grupos[$chave] = [
            'tecnico' => $r['tecnico'],
            'categoria' => $r['categoria'],
            'status' => array_fill_keys(
                [1, 2, 3, 4, 5, 6],
                0
            ),
            'total' => 0,
        ];
    }

    $grupos[$chave]['status'][$status]++;
    $grupos[$chave]['total']++;

    $categoria = $r['categoria'];

    $totaisCategorias[$categoria] =
        ($totaisCategorias[$categoria] ?? 0) + 1;
}

uasort(
    $grupos,
    static function ($a, $b) {
        $x = strcasecmp($a['tecnico'], $b['tecnico']);

        return $x !== 0
            ? $x
            : strcasecmp($a['categoria'], $b['categoria']);
    }
);

arsort($totaisCategorias);

$totalAtribuicoes = array_sum($resumo);
$totalUnicos = count($chamadosUnicos);
$maiorCategoria = max(
    1,
    ...array_values($totaisCategorias ?: [1])
);

$url = $_SERVER['PHP_SELF'];

Html::header(
    'Chamados por atendente',
    $url,
    'helpdesk',
    'Ticket'
);

echo '<div class="container-fluid mt-4 mb-5">';
echo '<h2>Chamados por Atendente e Categoria</h2>';
echo '<p class="text-muted">Transportes Poloni | Poloni ITSM</p>';

if ($erro !== null) {
    echo '<div class="alert alert-danger">' .
        poloniEscape($erro) .
        '</div>';
}

echo '<form method="GET" class="card card-body mb-4">';
echo '<div class="row g-3 align-items-end">';

echo '<div class="col-md-2">';
echo '<label class="form-label">Data inicial</label>';
echo '<input type="date" name="inicio" class="form-control" value="' .
    poloniEscape($inicio) . '">';
echo '</div>';

echo '<div class="col-md-2">';
echo '<label class="form-label">Data final</label>';
echo '<input type="date" name="fim" class="form-control" value="' .
    poloniEscape($fim) . '">';
echo '</div>';

echo '<div class="col-md-3">';
echo '<label class="form-label">Atendente</label>';
echo '<select name="atendente" class="form-select">';
echo '<option value="0">Todos</option>';

foreach ($tecnicos as $id => $nome) {
    $selected = $atendenteFiltro === (int) $id
        ? ' selected'
        : '';

    echo '<option value="' . (int) $id . '"' .
        $selected . '>' .
        poloniEscape($nome) .
        '</option>';
}

echo '</select></div>';

echo '<div class="col-md-3">';
echo '<label class="form-label">Categoria</label>';
echo '<select name="categoria" class="form-select">';
echo '<option value="-1"' .
    ($categoriaFiltro === -1 ? ' selected' : '') .
    '>Todas</option>';

foreach ($categorias as $id => $nome) {
    $selected = $categoriaFiltro === (int) $id
        ? ' selected'
        : '';

    echo '<option value="' . (int) $id . '"' .
        $selected . '>' .
        poloniEscape($nome) .
        '</option>';
}

echo '</select></div>';

echo '<div class="col-md-2">';
echo '<button type="submit" class="btn btn-primary w-100">';
echo 'Filtrar';
echo '</button></div>';

echo '</div></form>';

$cards = [
    ['Novo', $resumo[1]],
    ['Em Andamento', $resumo[2] + $resumo[3]],
    ['Pendente', $resumo[4]],
    ['Solucionado', $resumo[5]],
    ['Fechado', $resumo[6]],
    ['Total atribuído', $totalAtribuicoes],
];

echo '<div class="row g-3 mb-4">';

foreach ($cards as [$titulo, $numero]) {
    echo '<div class="col-6 col-md-4 col-xl-2">';
    echo '<div class="card h-100"><div class="card-body">';
    echo '<div class="text-muted small">' .
        poloniEscape($titulo) . '</div>';
    echo '<div class="fs-2 fw-bold">' .
        (int) $numero . '</div>';
    echo '</div></div></div>';
}

echo '</div>';

if ($erro === null) {
    echo '<p class="text-muted">';
    echo 'Chamados únicos: <strong>' .
        $totalUnicos . '</strong>';
    echo ' | Total de atribuições: <strong>' .
        $totalAtribuicoes . '</strong>';
    echo '</p>';
}

echo '<div class="row g-4">';

echo '<div class="col-xl-5">';
echo '<div class="card h-100">';
echo '<div class="card-header"><strong>';
echo 'Distribuição por categoria';
echo '</strong></div>';
echo '<div class="card-body">';

foreach ($totaisCategorias as $nome => $quantidade) {
    $percentual = round(
        100 * $quantidade / $maiorCategoria,
        1
    );

    echo '<div class="mb-3">';
    echo '<div class="d-flex justify-content-between gap-2">';
    echo '<small>' . poloniEscape($nome) . '</small>';
    echo '<strong>' . (int) $quantidade . '</strong>';
    echo '</div>';
    echo '<div class="progress" style="height:10px">';
    echo '<div class="progress-bar" style="width:' .
        $percentual . '%"></div>';
    echo '</div></div>';
}

if (!$totaisCategorias) {
    echo '<p class="text-muted">Nenhum chamado encontrado.</p>';
}

echo '</div></div></div>';

echo '<div class="col-xl-7">';
echo '<div class="card">';
echo '<div class="card-header"><strong>';
echo 'Atendente x Categoria x Situação';
echo '</strong></div>';
echo '<div class="table-responsive">';
echo '<table class="table table-striped table-hover mb-0">';
echo '<thead><tr>';
echo '<th>Atendente</th><th>Categoria</th>';
echo '<th>Novos</th><th>Abertos</th>';
echo '<th>Pend.</th><th>Soluc.</th>';
echo '<th>Fech.</th><th>Total</th>';
echo '</tr></thead><tbody>';

foreach ($grupos as $g) {
    $s = $g['status'];

    echo '<tr>';
    echo '<td>' . poloniEscape($g['tecnico']) . '</td>';
    echo '<td>' . poloniEscape($g['categoria']) . '</td>';
    echo '<td>' . $s[1] . '</td>';
    echo '<td>' . ($s[2] + $s[3]) . '</td>';
    echo '<td>' . $s[4] . '</td>';
    echo '<td>' . $s[5] . '</td>';
    echo '<td>' . $s[6] . '</td>';
    echo '<td><strong>' . $g['total'] . '</strong></td>';
    echo '</tr>';
}

if (!$grupos) {
    echo '<tr><td colspan="8" class="text-center">';
    echo 'Nenhum chamado encontrado.';
    echo '</td></tr>';
}

echo '</tbody></table></div></div></div>';
echo '</div>';

echo '<p class="text-muted small mt-3">';
echo 'Período pela data de abertura. ';
echo 'Situações consideradas no estado atual do chamado. ';
echo 'Chamados compartilhados podem aparecer na carteira ';
echo 'de mais de um atendente.';
echo '</p>';

echo '</div>';


// POLONI_GRAFICOS_CATEGORIA_V2
// Dados autorizados previamente por Ticket::can; nao consultar banco novamente.
$visaoGrafico = (($_GET['visao'] ?? 'categoria') === 'atendente') ? 'atendente' : 'categoria';
$detalheVisao = (string) ($_GET['detalhe_visao'] ?? '');
$detalheId = filter_var($_GET['detalhe_id'] ?? null, FILTER_VALIDATE_INT);
$detalheStatus = (string) ($_GET['detalhe_status'] ?? 'todos');
$statusValidos = ['todos', 'novos', 'abertos', 'pendentes', 'solucionados', 'fechados'];
if (!in_array($detalheStatus, $statusValidos, true)) {
    $detalheStatus = 'todos';
}
$temDetalhe = ($detalheVisao === $visaoGrafico && $detalheId !== null && $detalheId !== false && $detalheId >= 0);
$statusConfere = static function (int $status, string $filtro): bool {
    return match ($filtro) {
        'novos' => $status === 1,
        'abertos' => in_array($status, [2,3], true),
        'pendentes' => $status === 4,
        'solucionados' => $status === 5,
        'fechados' => $status === 6,
        default => in_array($status, [1,2,3,4,5,6], true),
    };
};
$nomesStatus = [
    'novos' => 'Novo', 'abertos' => 'Em Andamento',
    'pendentes' => 'Pendente', 'solucionados' => 'Solucionado',
    'fechados' => 'Fechado'
];
// POLONI_STATUS_CORES_V8_FASE1 - cores de situacoes NATIVAS
$coresStatus = [
    'novos' => '#249653', 'abertos' => '#F4C542',
    'pendentes' => '#8546B8', 'solucionados' => '#2878CD',
    'fechados' => '#202329'
];
$coresPizza = [
    '#f5b942','#4472c4','#45a078','#e17865','#956ac8',
    '#3fa7bd','#c8a34c','#da79ab','#78909c','#8bc34a',
    '#c47b49','#607d8b'
];
$dadosGrafico = [];
$registrosVisiveis = [];
foreach ($registros as $r) {
    if ($atendenteFiltro !== 0 && (int)$r['tecnico_id'] !== $atendenteFiltro) {
        continue;
    }
    if ($categoriaFiltro !== -1 && (int)$r['categoria_id'] !== $categoriaFiltro) {
        continue;
    }
    if ((int)$r['status'] < 1 || (int)$r['status'] > 6) {
        continue;
    }
    $registrosVisiveis[] = $r;
    $idGrupo = $visaoGrafico === 'atendente' ? (int)$r['tecnico_id'] : (int)$r['categoria_id'];
    $nomeGrupo = $visaoGrafico === 'atendente' ? $r['tecnico'] : $r['categoria'];
    if (!isset($dadosGrafico[$idGrupo])) {
        $dadosGrafico[$idGrupo] = [
            'nome' => $nomeGrupo,
            'total' => 0,
            'status' => array_fill_keys(array_keys($nomesStatus), 0)
        ];
    }
    $dadosGrafico[$idGrupo]['total']++;
    foreach ($nomesStatus as $chaveStatus => $_) {
        if ($statusConfere((int)$r['status'], $chaveStatus)) {
            $dadosGrafico[$idGrupo]['status'][$chaveStatus]++;
            break;
        }
    }
}
uasort($dadosGrafico, static fn($a,$b) => ($b['total'] <=> $a['total']) ?: strcasecmp($a['nome'],$b['nome']));
$linkDetalhe = static function (int $id, string $status = 'todos') use ($inicio, $fim, $atendenteFiltro, $categoriaFiltro, $visaoGrafico): string {
    $params = [
        'inicio' => $inicio, 'fim' => $fim,
        'atendente' => $atendenteFiltro, 'categoria' => $categoriaFiltro,
        'visao' => $visaoGrafico, 'detalhe_visao' => $visaoGrafico,
        'detalhe_id' => $id, 'detalhe_status' => $status
    ];
    return '?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986).'#poloni-detalhamento';
};

echo '<div class="card mt-4 mb-3"><div class="card-body">';
echo '<form method="GET" class="d-flex flex-wrap align-items-end gap-3">';
foreach (['inicio' => $inicio, 'fim' => $fim, 'atendente' => $atendenteFiltro, 'categoria' => $categoriaFiltro] as $k => $v) {
    echo '<input type="hidden" name="'.poloniEscape($k).'" value="'.poloniEscape($v).'">';
}
echo '<div><label class="form-label" for="poloni-visao"><strong>Agrupar os gráficos por</strong></label>';
echo '<select id="poloni-visao" name="visao" class="form-select" onchange="this.form.submit()">';
echo '<option value="categoria"'.($visaoGrafico==='categoria'?' selected':'').'>Categoria</option>';
echo '<option value="atendente"'.($visaoGrafico==='atendente'?' selected':'').'>Atendente</option>';
echo '</select></div><button type="submit" class="btn btn-primary">Aplicar visão</button>';
echo '<span class="text-muted small">Clique nas fatias, legendas ou segmentos das barras para ver os chamados.</span>';
echo '</form></div></div>';
echo '<div class="row g-4">';
echo '<div class="col-12 col-xl-5"><div class="card h-100">';
echo '<div class="card-header"><strong>Distribuição por '.($visaoGrafico==='atendente'?'atendente':'categoria').'</strong></div>';
echo '<div class="card-body">';
$totalGrafico = array_sum(array_column($dadosGrafico, 'total'));
if ($totalGrafico > 0) {
    echo '<svg viewBox="0 0 300 300" role="img" aria-label="Distribuição de chamados" style="width:min(100%,320px);display:block;margin:8px auto 18px">';
    $anguloInicial = -90.0;
    $indiceCor = 0;
    foreach ($dadosGrafico as $id => $g) {
        $angulo = 360.0 * $g['total'] / $totalGrafico;
        $cor = $coresPizza[$indiceCor % count($coresPizza)];
        $urlFat = poloniEscape($linkDetalhe((int)$id));
        echo '<a href="'.$urlFat.'"><title>'.poloniEscape($g['nome'].' — '.$g['total'].' chamados').'</title>';
        if ($angulo >= 359.999) {
            echo '<circle cx="150" cy="150" r="125" fill="'.$cor.'" />';
        } else {
            $inicioRad = deg2rad($anguloInicial);
            $fimRad = deg2rad($anguloInicial + $angulo);
            $x1 = 150 + 125*cos($inicioRad); $y1 = 150 + 125*sin($inicioRad);
            $x2 = 150 + 125*cos($fimRad); $y2 = 150 + 125*sin($fimRad);
            $large = $angulo > 180 ? 1 : 0;
            $d = sprintf('M 150 150 L %.5f %.5f A 125 125 0 %d 1 %.5f %.5f Z', $x1,$y1,$large,$x2,$y2);
            echo '<path d="'.$d.'" fill="'.$cor.'" stroke="white" stroke-width="0.5" />';
        }
        echo '</a>';
        $anguloInicial += $angulo;
        $indiceCor++;
    }
    echo '</svg><div class="d-flex flex-column gap-2">';
    $indiceCor=0;
    foreach ($dadosGrafico as $id => $g) {
        $cor=$coresPizza[$indiceCor % count($coresPizza)];
        $pct = number_format(100*$g['total']/$totalGrafico,1,',','.');
        echo '<a class="d-flex align-items-start gap-2 text-decoration-none" href="'.poloniEscape($linkDetalhe((int)$id)).'">';
        echo '<span style="background:'.$cor.';width:12px;min-width:12px;height:12px;margin-top:3px;border-radius:3px"></span>';
        echo '<span class="flex-grow-1">'.poloniEscape($g['nome']).'</span>';
        echo '<strong>'.(int)$g['total'].' ('.$pct.'%)</strong></a>';
        $indiceCor++;
    }
    echo '</div>';
} else {
    echo '<p class="text-muted">Nenhum chamado para os filtros selecionados.</p>';
}
echo '</div></div></div>';
echo '<div class="col-12 col-xl-7"><div class="card h-100">';
echo '<div class="card-header"><strong>Situações por '.($visaoGrafico==='atendente'?'atendente':'categoria').'</strong></div>';
echo '<div class="card-body">';
echo '<div class="d-flex flex-wrap gap-3 mb-4">';
foreach ($nomesStatus as $k=>$rotulo) {
    echo '<span class="small"><span style="display:inline-block;width:12px;height:12px;border-radius:2px;margin-right:5px;background:'.$coresStatus[$k].'"></span>'.poloniEscape($rotulo).'</span>';
}
echo '</div>';
foreach ($dadosGrafico as $id=>$g) {
    echo '<div class="mb-3">';
    echo '<div class="d-flex justify-content-between gap-2"><a href="'.poloniEscape($linkDetalhe((int)$id)).'">'.poloniEscape($g['nome']).'</a><strong>'.(int)$g['total'].'</strong></div>';
    echo '<div class="d-flex overflow-hidden rounded" style="height:23px;background:#e5e7eb">';
    foreach ($nomesStatus as $k=>$rotulo) {
        $n = $g['status'][$k];
        if (!$n) continue;
        $pct = number_format(100*$n/$g['total'],5,'.','');
        echo '<a href="'.poloniEscape($linkDetalhe((int)$id,$k)).'" title="'.poloniEscape($rotulo.': '.$n).'" aria-label="'.poloniEscape($g['nome'].' — '.$rotulo.': '.$n).'" style="display:block;width:'.$pct.'%;background:'.$coresStatus[$k].'"></a>';
    }
    echo '</div><div class="text-muted small mt-1">';
    $partes=[];
    foreach ($nomesStatus as $k=>$rotulo) {
        if ($g['status'][$k] > 0) {
            $partes[] = '<a href="'.poloniEscape($linkDetalhe((int)$id,$k)).'">'.poloniEscape($rotulo).': '.(int)$g['status'][$k].'</a>';
        }
    }
    echo implode(' | ', $partes).'</div></div>';
}
if (!$dadosGrafico) echo '<p class="text-muted">Nenhum chamado para os filtros selecionados.</p>';
echo '</div></div></div></div>';

echo '<section class="card mt-4" id="poloni-detalhamento">';
echo '<div class="card-header"><strong>Detalhamento dos chamados</strong></div><div class="card-body">';
if (!$temDetalhe) {
    echo '<p class="text-muted mb-0">Selecione uma fatia, legenda ou segmento de barra para visualizar os chamados e abrir o registro original no GLPI.</p>';
} else {
    $nomeSelecionado=$dadosGrafico[$detalheId]['nome'] ?? null;
    $selecionados=[];
    foreach ($registrosVisiveis as $r) {
        $idGrupo=$visaoGrafico==='atendente'?(int)$r['tecnico_id']:(int)$r['categoria_id'];
        if ($idGrupo===$detalheId && $statusConfere((int)$r['status'],$detalheStatus)) {
            $selecionados[(int)$r['id']]=$r;
        }
    }
    $rotuloStatus=$detalheStatus==='todos'?'Todos os status':($nomesStatus[$detalheStatus]??'Todos os status');
    echo '<p><strong>'.poloniEscape($nomeSelecionado??'Grupo selecionado').'</strong> — '.poloniEscape($rotuloStatus).' — '.count($selecionados).' chamado(s)</p>';
    if ($selecionados) {
        echo '<div class="table-responsive"><table class="table table-striped table-hover"><thead><tr><th>ID</th><th>Título</th><th>Atendente</th><th>Categoria</th><th>Aberto em</th><th>Status</th></tr></thead><tbody>';
        $limiteExibicao=200;
        foreach (array_slice($selecionados,0,$limiteExibicao,true) as $r) {
            $id=(int)$r['id'];
            $statusLabel='';
            foreach ($nomesStatus as $k=>$nome) {
                if ($statusConfere((int)$r['status'],$k)) { $statusLabel=$nome; break; }
            }
            $ticketUrl='/front/ticket.form.php?id='.$id;
            echo '<tr><td><a href="'.poloniEscape($ticketUrl).'" target="_blank" rel="noopener noreferrer">#'.$id.'</a></td>';
            echo '<td><a href="'.poloniEscape($ticketUrl).'" target="_blank" rel="noopener noreferrer">'.poloniEscape($r['titulo']??'Chamado #'.$id).'</a></td>';
            echo '<td>'.poloniEscape($r['tecnico']).'</td><td>'.poloniEscape($r['categoria']).'</td>';
            echo '<td>'.poloniEscape($r['data_abertura']??'').'</td><td>'.poloniEscape($statusLabel).'</td></tr>';
        }
        echo '</tbody></table></div>';
        if (count($selecionados)>$limiteExibicao) echo '<p class="text-muted">Exibindo os primeiros '.$limiteExibicao.' chamados. Refine os filtros para visualizar os demais.</p>';
    } else {
        echo '<p class="text-muted">Nenhum chamado corresponde ao detalhamento selecionado.</p>';
    }
}
echo '</div></section>';
// FIM_POLONI_GRAFICOS_CATEGORIA_V2

// POLONI_KANBAN_CHAMADOS_V1 - somente dados previamente autorizados.
$kbAgrupar = ($_GET['kanban_agrupar'] ?? 'categoria') === 'atendente' ? 'atendente' : 'categoria';
$kbAtendente = max(0,(int)($_GET['kanban_atendente'] ?? ($atendenteFiltro ?? 0)));
$kbRows=[];
foreach($registros as $r) {
    if($atendenteFiltro !== 0 && (int)$r['tecnico_id'] !== $atendenteFiltro) continue;
    if($categoriaFiltro !== -1 && (int)$r['categoria_id'] !== $categoriaFiltro) continue;
    if($kbAtendente && (int)$r['tecnico_id'] !== $kbAtendente) continue;
    $status=(int)$r['status'];
    if($status<1 || $status>6) continue;
    $kbRows[$r['id'].':'.$r['tecnico_id']]=$r;
}
$kbColunas=[
    'Novo'=>[1], 'Em Andamento'=>[2,3], 'Pendente'=>[4],
    'Solucionado'=>[5], 'Fechado'=>[6]
];
$kbCores=[
    'Novo'=>'#249653', 'Em Andamento'=>'#F4C542',
    'Pendente'=>'#8546B8', 'Solucionado'=>'#2878CD',
    'Fechado'=>'#202329'
];
echo '<section class="card mt-4" id="poloni-kanban"><div class="card-header"><strong>Kanban de chamados por categoria e atendente</strong></div><div class="card-body">';
echo '<form method="GET" class="row g-2 mb-3">';
foreach(['inicio'=>$inicio,'fim'=>$fim,'atendente'=>$atendenteFiltro,'categoria'=>$categoriaFiltro,'visao'=>($_GET['visao']??'categoria')] as $ch=>$val) {
    echo '<input type="hidden" name="'.poloniEscape($ch).'" value="'.poloniEscape($val).'">';
}
echo '<div class="col-md-4"><label class="form-label">Atendente no Kanban</label><select name="kanban_atendente" class="form-select"><option value="0">Todos os atendentes</option>';
foreach($tecnicos as $id=>$nome) echo '<option value="'.(int)$id.'"'.($kbAtendente===(int)$id?' selected':'').'>'.poloniEscape($nome).'</option>';
echo '</select></div><div class="col-md-4"><label class="form-label">Organização dos cartões</label><select name="kanban_agrupar" class="form-select">';
foreach(['categoria'=>'Por categoria','atendente'=>'Por atendente'] as $value=>$name) echo '<option value="'.$value.'"'.($kbAgrupar===$value?' selected':'').'>'.$name.'</option>';
echo '</select></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100">Aplicar</button></div></form>';
echo '<p class="small text-muted">Quadro somente de leitura. Cada cartão abre o chamado original; atribuições compartilhadas podem aparecer em mais de um atendente.</p>';
echo '<div class="row g-2" style="flex-wrap:nowrap;overflow-x:auto;padding-bottom:16px">';
foreach($kbColunas as $nome=>$statuses) {
    $selected=array_values(array_filter($kbRows,static fn($r)=>in_array((int)$r['status'],$statuses,true)));
    echo '<div class="col" style="min-width:240px;max-width:400px;flex:1 0 240px"><div class="card h-100"><div class="card-header d-flex justify-content-between" style="background:'.poloniEscape($kbCores[$nome] ?? '#eeeeee').';color:'.($nome==='Em Andamento'?'#302600':'#ffffff').';"><strong>'.poloniEscape($nome).'</strong><span class="badge bg-secondary">'.count($selected).'</span></div><div class="card-body" style="min-height:160px;max-height:520px;overflow:auto">';
    if(!$selected) echo '<div class="small text-muted">Nenhum chamado</div>';
    $grouped=[];
    foreach($selected as $r) {
        $key=$kbAgrupar==='categoria' ? (string)$r['categoria'] : (string)$r['tecnico'];
        $grouped[$key][]=$r;
    }
    ksort($grouped,SORT_NATURAL|SORT_FLAG_CASE);
    foreach($grouped as $grupo=>$items) {
        echo '<div class="small fw-bold text-muted mt-3 mb-2">'.poloniEscape($grupo).' ('.count($items).')</div>';
        $shown=0;
        foreach($items as $r) {
            if($shown++>=80){echo '<div class="small text-muted">Mais itens neste grupo: use filtros para reduzir.</div>';break;}
            $id=(int)$r['id'];
            echo '<a href="/front/ticket.form.php?id='.$id.'" target="_blank" rel="noopener" class="d-block text-decoration-none border rounded p-2 mb-2 bg-body" title="Abrir chamado #'.$id.'"><strong>#'.$id.'</strong><div class="small">'.poloniEscape($kbAgrupar==='categoria'?$r['tecnico']:$r['categoria']).'</div></a>';
        }
    }
    echo '</div></div></div>';
}
echo '</div></div></section>';
// FIM_POLONI_KANBAN_CHAMADOS_V1

echo '<script>'; readfile(dirname(__DIR__) . '/js/poloni_pdf_export.js'); echo '</script>'; // poloni-pdf-inline-v2
Html::footer();
