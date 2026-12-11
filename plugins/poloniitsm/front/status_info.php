<?php
/** Read-only effective Poloni classification for one ticket. */
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/inc/includes.php';
global $DB;
header('Content-Type: application/json; charset=utf-8');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || !Session::haveRight('ticket', READ)) {
    http_response_code(403);
    echo '{}';
    exit;
}
$ticket = new Ticket();
if (!$ticket->getFromDB((int) $id) || !$ticket->can((int) $id, READ)) {
    http_response_code(404);
    echo '{}';
    exit;
}
$native = (int) $ticket->fields['status'];
$query = "SELECT s.code,s.native_status FROM glpi_plugin_poloniitsm_ticketstatuses ts "
    . "JOIN glpi_plugin_poloniitsm_statuses s ON s.id=ts.statuses_id "
    . "WHERE ts.tickets_id=" . (int)$id . " AND s.is_active=1 LIMIT 1";
$result = $DB->doQuery($query);
$code = null;
if ($result && ($row = $DB->fetchAssoc($result))) {
    $compatible = $row['code'] === 'em_andamento'
        ? in_array($native, [2, 3], true)
        : (int)$row['native_status'] === $native;
    if ($compatible) $code = $row['code'];
}
echo json_encode(['code' => $code], JSON_UNESCAPED_UNICODE);
