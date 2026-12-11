<?php
global $DB;

function pcEsc($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function pcError($code, $msg) {
    http_response_code($code);
    exit(pcEsc($msg));
}

$id = (int)($_POST['ticket_id'] ?? $_GET['ticket_id'] ?? 0);
$ticket = new \Ticket();

if ($id <= 0 || !$ticket->getFromDB($id)
    || (int)($ticket->fields['is_deleted'] ?? 0) !== 0) {
    pcError(404, 'Chamado nao encontrado.');
}

if (!$ticket->canViewItem()) {
    pcError(403, 'Sem permissao para visualizar o chamado.');
}

$status = (int)($ticket->fields['status'] ?? 0);
$closed = in_array($status, [5, 6], true);
$canEdit = !$closed && $ticket->can($id, UPDATE);

$table = 'glpi_plugin_polonichecklist_ticketitems';

if (!$DB->tableExists($table)) {
    pcError(503, 'Tabela do checklist nao encontrada.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canEdit) {
        pcError(403, 'Checklist bloqueado ou sem permissao.');
    }

    $action = (string)($_POST['action'] ?? '');
    $itemId = (int)($_POST['item_id'] ?? 0);

    if ($action === 'add') {
        $name = trim((string)($_POST['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 255) {
            pcError(400, 'Informe um item de ate 255 caracteres.');
        }

        $res = $DB->doQuery(
            'SELECT COALESCE(MAX(sort_order),0) AS mx FROM '
            . $table . ' WHERE tickets_id=' . $id
        );
        if (!$res) {
            pcError(500, 'Falha ao consultar a ordem dos itens.');
        }
        $row = $DB->fetchAssoc($res);
        $order = (int)($row['mx'] ?? 0) + 1;

        if (!$DB->insert($table, [
            'tickets_id' => $id,
            'name' => $name,
            'sort_order' => $order,
            'is_done' => 0
        ])) {
            pcError(500, 'Erro ao adicionar item.');
        }

    } elseif ($action === 'toggle' || $action === 'remove') {
        if ($itemId <= 0) {
            pcError(400, 'Item invalido.');
        }

        $res = $DB->doQuery(
            'SELECT id,is_done FROM ' . $table
            . ' WHERE id=' . $itemId
            . ' AND tickets_id=' . $id . ' LIMIT 1'
        );

        $item = $res ? $DB->fetchAssoc($res) : false;

        if (!$item) {
            pcError(404, 'Item nao localizado neste chamado.');
        }

        if ($action === 'toggle') {
            $done = (int)$item['is_done'] === 1 ? 0 : 1;

            if (!$DB->update($table, [
                'is_done' => $done,
                'users_id_done' => $done
                    ? (int)\Session::getLoginUserID() : 0,
                'date_done' => $done ? date('Y-m-d H:i:s') : null
            ], ['id' => $itemId, 'tickets_id' => $id])) {
                pcError(500, 'Erro ao atualizar item.');
            }
        } else {
            if (!$DB->delete($table, [
                'id' => $itemId,
                'tickets_id' => $id
            ])) {
                pcError(500, 'Erro ao excluir item.');
            }
        }
    } else {
        pcError(400, 'Acao invalida.');
    }

    header('Location: ticketchecklist.php?ticket_id=' . $id, true, 303);
    exit;
}

$rows = [];
$res = $DB->doQuery(
    'SELECT id,name,is_done,date_done FROM ' . $table
    . ' WHERE tickets_id=' . $id
    . ' ORDER BY sort_order,id'
);

if (!$res) {
    pcError(500, 'Falha ao consultar checklist.');
}

while ($row = $DB->fetchAssoc($res)) {
    $rows[] = $row;
}

$total = count($rows);
$done = count(array_filter($rows,
    fn($r) => (int)$r['is_done'] === 1
));
$pct = $total ? (int)round(100 * $done / $total) : 0;
$csrf = \Session::getNewCSRFToken();
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
:root{color-scheme:dark}
*{box-sizing:border-box}
body{margin:0;padding:18px;font:14px system-ui,sans-serif;
background:transparent;color:#e8f0fa}
.wrap{max-width:1000px;margin:auto}
.header{display:flex;justify-content:space-between;align-items:center}
.muted{color:#afbdcd;font-size:12px}
.progress{background:#35465a;height:10px;border-radius:9px;
overflow:hidden;margin:12px 0 20px}
.bar{height:100%;background:#37b58c}
.item{display:flex;align-items:center;gap:12px;padding:12px;
border:1px solid #3d5065;background:#243244;border-radius:8px;
margin:8px 0}
.label{flex:1;overflow-wrap:anywhere}
.done{text-decoration:line-through;color:#9fdfc6}
form{margin:0}
button{cursor:pointer;border:1px solid #52718c;border-radius:7px;
background:#2b465d;color:#e8f0fa;padding:9px 13px}
button:hover{background:#385b76}
button:disabled{cursor:not-allowed;opacity:.5}
.add{display:flex;gap:8px;margin-top:18px}
.add input{flex:1;min-width:0;background:#1c2938;color:#fff;
border:1px solid #50647b;border-radius:7px;padding:11px}
.hint{margin-top:15px;padding:12px;background:#29384b;
border:1px solid #43576d;border-radius:8px;color:#c8d8e8}
</style>
</head>
<body>
<div class="wrap">
<div class="header">
  <div>
    <strong>Checklist do chamado #<?= $id ?></strong>
    <div class="muted"><?= $done ?> de <?= $total ?> itens concluidos</div>
  </div>
  <strong><?= $pct ?>%</strong>
</div>
<div class="progress">
  <div class="bar" style="width:<?= $pct ?>%"></div>
</div>

<?php foreach ($rows as $r): ?>
<div class="item">
  <form method="post">
    <input type="hidden" name="_glpi_csrf_token" value="<?= pcEsc($csrf) ?>">
    <input type="hidden" name="ticket_id" value="<?= $id ?>">
    <input type="hidden" name="item_id" value="<?= (int)$r['id'] ?>">
    <input type="hidden" name="action" value="toggle">
    <button <?= $canEdit ? '' : 'disabled' ?> title="Marcar ou desmarcar">
      <?= (int)$r['is_done'] ? '&#10003;' : '&#9633;' ?>
    </button>
  </form>
  <div class="label <?= (int)$r['is_done'] ? 'done' : '' ?>">
    <?= pcEsc($r['name']) ?>
    <?php if ($r['date_done']): ?>
      <div class="muted"><?= pcEsc($r['date_done']) ?></div>
    <?php endif; ?>
  </div>
  <?php if ($canEdit): ?>
  <form method="post" onsubmit="return confirm('Excluir este item?')">
    <input type="hidden" name="_glpi_csrf_token" value="<?= pcEsc($csrf) ?>">
    <input type="hidden" name="ticket_id" value="<?= $id ?>">
    <input type="hidden" name="item_id" value="<?= (int)$r['id'] ?>">
    <input type="hidden" name="action" value="remove">
    <button>Excluir</button>
  </form>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<?php if (!$rows): ?>
<p class="muted">Nenhum item cadastrado neste chamado.</p>
<?php endif; ?>

<?php if ($canEdit): ?>
<form method="post" class="add">
  <input type="hidden" name="_glpi_csrf_token" value="<?= pcEsc($csrf) ?>">
  <input type="hidden" name="ticket_id" value="<?= $id ?>">
  <input type="hidden" name="action" value="add">
  <input name="name" maxlength="255" required
         placeholder="Descreva a proxima atividade...">
  <button>Adicionar item</button>
</form>
<?php else: ?>
<div class="hint">
Checklist somente para consulta: chamado solucionado,
fechado ou usuario sem permissao de edicao.
</div>
<?php endif; ?>

<div class="hint">
O percentual deste checklist e independente
do status e da conclusao nativa do chamado.
</div>
</div>
</body>
</html>
