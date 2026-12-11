<?php
/** Poloni ITSM V9.2: selector de situacao do chamado. */
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/inc/includes.php';
global $DB, $CFG_GLPI;
Session::checkRight('ticket', READ);

function poloniV92E(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$id = (int) $id;
$ticket = new Ticket();
if ($id <= 0 || !$ticket->getFromDB($id) || !$ticket->can($id, READ)) {
    Html::displayRightError();
    exit;
}
$canUpdate = $ticket->can($id, UPDATE);
$native = (int) $ticket->fields['status'];
$nativeByCode = [
    'novo' => 1, 'em_andamento' => 2,
    'pendente_usuario' => 4, 'pendente' => 4,
    'solucionado' => 5, 'fechado' => 6, 'cancelado' => 6,
];

$select = static function (string $sql) use ($DB): array {
    $result = $DB->doQuery($sql);
    $rows = [];
    while ($r = $DB->fetchAssoc($result)) {
        $rows[] = $r;
    }
    return $rows;
};

$warning = '';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canUpdate) {
        http_response_code(403);
        $warning = 'Sem permissao para alterar este chamado.';
    } else {
        $choice = (string) ($_POST['poloni_status'] ?? '');
        $comment = trim((string) ($_POST['justificativa'] ?? ''));
        $allowed = $select('SELECT id, code, name, native_status FROM glpi_plugin_poloniitsm_statuses WHERE is_active = 1');
        $chosen = null;
        foreach ($allowed as $r) {
            if ($r['code'] === $choice && isset($nativeByCode[$choice])) {
                $chosen = $r;
                break;
            }
        }
        if ($chosen === null) {
            $warning = 'Situacao invalida.';
        } elseif ($choice === 'cancelado' && $native !== 6) {
            $warning = 'Para marcar Cancelado, encerre primeiro o chamado pelo fluxo nativo do GLPI. Depois volte aqui para classifica-lo como Cancelado.';
        } elseif ($choice === 'solucionado' && $native !== 5) {
            $warning = 'Registre primeiro a solucao pelo fluxo nativo do GLPI; depois aplique o rotulo Solucionado.';
        } else {
            $target = $nativeByCode[$choice];
            // Preserve PLANNED (3) while presenting "Em Andamento".
            if ($choice === 'em_andamento' && $native === 3) {
                $target = 3;
            }
            $stateOK = true;
            if ($target !== $native) {
                $stateOK = (bool) $ticket->update(['id' => $id, 'status' => $target]);
                if ($stateOK) {
                    $ticket->getFromDB($id);
                    $stateOK = (int) $ticket->fields['status'] === $target;
                }
            }
            if (!$stateOK) {
                $warning = 'O GLPI nao permitiu esta transicao. Verifique as permissoes, o ciclo de vida e os campos obrigatorios. Nenhuma classificacao Poloni foi gravada.';
            } else {
                $sid = (int) $chosen['id'];
                $uid = (int) Session::getLoginUserID();
                $c = $DB->escape(mb_substr($comment, 0, 2000));
                $sql = "INSERT INTO glpi_plugin_poloniitsm_ticketstatuses (tickets_id, statuses_id, users_id_editor, comment) "
                    . "VALUES ($id, $sid, $uid, '$c') "
                    . "ON DUPLICATE KEY UPDATE statuses_id = VALUES(statuses_id), users_id_editor = VALUES(users_id_editor), comment = VALUES(comment), date_mod = CURRENT_TIMESTAMP";
                if ($DB->doQuery($sql)) {
                    $message = 'Situacao Poloni salva com sucesso.';
                } else {
                    $warning = 'O status nativo pode ter sido atualizado, mas o registro Poloni falhou. Recarregue a ficha para conferir.';
                }
            }
        }
    }
}

$native = (int) $ticket->fields['status'];
$statuses = $select('SELECT id, code, name, color, native_status FROM glpi_plugin_poloniitsm_statuses WHERE is_active=1 ORDER BY sort_order, id');
$assigned = $select("SELECT s.code, s.name, s.color, s.native_status FROM glpi_plugin_poloniitsm_ticketstatuses ts JOIN glpi_plugin_poloniitsm_statuses s ON s.id=ts.statuses_id WHERE ts.tickets_id=$id LIMIT 1");
$current = null;
if ($assigned) {
    $cand = $assigned[0];
    $compatible = $cand['code'] === 'em_andamento'
        ? in_array($native, [2, 3], true)
        : ((int) $cand['native_status'] === $native);
    if ($compatible) {
        $current = $cand;
    }
}
if ($current === null) {
    foreach ($statuses as $s) {
        if (($s['code'] === 'em_andamento' && in_array($native, [2, 3], true))
            || ($s['code'] === 'pendente' && $native === 4)
            || ($s['code'] === 'fechado' && $native === 6)
            || (in_array($s['code'], ['novo', 'solucionado'], true) && (int)$s['native_status'] === $native)) {
            $current = $s;
            break;
        }
    }
}

Html::header('Situacao Poloni', $_SERVER['PHP_SELF'], 'helpdesk', 'Ticket');
echo '<div class="container-fluid mt-4 mb-5" style="max-width:900px">';
echo '<h2>Situacao Poloni - Chamado #'. $id .'</h2>';
echo '<p><a class="btn btn-outline-secondary" href="'.poloniV92E($CFG_GLPI['root_doc']).'/front/ticket.form.php?id='.$id.'">Voltar ao chamado</a></p>';
if ($message !== '') echo '<div class="alert alert-success">'.poloniV92E($message).'</div>';
if ($warning !== '') echo '<div class="alert alert-warning">'.poloniV92E($warning).'</div>';
if ($current) {
    echo '<p>Situacao efetiva: <span style="display:inline-block;padding:8px 15px;border-radius:8px;background:'.poloniV92E($current['color']).';color:'.(in_array($current['code'], ['em_andamento','pendente_usuario'],true)?'#302600':'#fff').';font-weight:700">'.poloniV92E($current['name']).'</span></p>';
}
echo '<p class="text-muted">Status interno GLPI: '. $native .'. O cadastro personalizado nao substitui as regras nativas de SLA, solucao e encerramento.</p>';
if ($assigned && $current === null) echo '<div class="alert alert-info">Foi encontrada uma classificacao anterior incompativel com o estado atual; prevalece o estado nativo.</div>';
if ($canUpdate) {
    echo '<form method="post" action="?id='.$id.'" class="card"><div class="card-body">';
    echo '<input type="hidden" name="id" value="'.$id.'">';
    echo '<label class="form-label" for="poloni-status">Situacao Poloni</label><select id="poloni-status" name="poloni_status" class="form-select" required>';
    foreach ($statuses as $s) {
        $selected = $current && $current['code'] === $s['code'] ? ' selected' : '';
        echo '<option value="'.poloniV92E($s['code']).'"'.$selected.'>'.poloniV92E($s['name']).'</option>';
    }
    echo '</select><label class="form-label mt-3" for="justificativa">Justificativa ou observacao</label>';
    echo '<textarea id="justificativa" name="justificativa" class="form-control" maxlength="2000" rows="3"></textarea>';
    echo '<p class="small text-muted mt-2">Cancelado so pode ser selecionado para chamados ja fechados; Solucionado requer solucao registrada no GLPI. Mudancas de estado seguem as regras nativas.</p>';
    echo '<button type="submit" class="btn btn-primary mt-2">Salvar situacao</button>';
    echo '</div></form>';
} else {
    echo '<p class="text-muted">Sua conta pode visualizar, mas nao alterar este chamado.</p>';
}
echo '</div>';
Html::footer();
