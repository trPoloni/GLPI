<?php
/** Poloni V9.3: synchronize business status after native Ticket save. */
class PluginPoloniitsmStatussync
{
    private static array $pending = [];

    private static function nativeFor(string $code, int $current): ?int
    {
        return match ($code) {
            'novo' => 1,
            'em_andamento' => $current === 3 ? 3 : 2,
            'pendente_usuario', 'pendente' => 4,
            'solucionado' => 5,
            'fechado', 'cancelado' => 6,
            default => null,
        };
    }

    private static function capture(Ticket $ticket): void
    {
        $choice = (string) ($ticket->input['poloni_status'] ?? $_POST['poloni_status'] ?? '');
        $id = spl_object_id($ticket);
        $existing = (int) ($ticket->fields['status'] ?? 0);
        $target = self::nativeFor($choice, $existing);
        if ($target === null || $choice === '') {
            unset(self::$pending[$id]);
            return;
        }
        $nativePosted = (int) ($ticket->input['status'] ?? $_POST['status'] ?? $existing);
        // Never accept a business classification that disagrees with the native form.
        if ($nativePosted !== $target) {
            unset(self::$pending[$id]);
            return;
        }
        // Fechado exige passagem anterior por Solucionado (status 5).
        // Cancelado e uma excecao administrativa distinta de Fechado.
        if ($choice === 'fechado' && !in_array($existing, [5, 6], true)) {
            unset(self::$pending[$id]);
            return;
        }
        if ($choice === 'cancelado' && ($existing === 5 || $existing === 0)) {
            unset(self::$pending[$id]);
            return;
        }
        // Permite solucionar chamados existentes. O GLPI valida a transicao e a solucao.
        if ($choice === 'solucionado' && $existing === 6) {
            unset(self::$pending[$id]);
            return;
        }
        self::$pending[$id] = $choice;
    }

    public static function beforeAdd($item): void
    {
        if ($item instanceof Ticket) {
            self::capture($item);
        }
    }

    public static function beforeUpdate($item): void
    {
        if ($item instanceof Ticket) {
            self::capture($item);
        }
    }

    public static function afterAdd($item): void
    {
        if ($item instanceof Ticket) {
            self::finish($item);
        }
    }

    public static function afterUpdate($item): void
    {
        if ($item instanceof Ticket) {
            self::finish($item);
        }
    }

    private static function finish(Ticket $ticket): void
    {
        global $DB;
        $key = spl_object_id($ticket);
        $choice = self::$pending[$key] ?? null;
        unset(self::$pending[$key]);
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return;
        }
        $native = (int) ($ticket->fields['status'] ?? 0);
        if ($choice === null) {
            // Native API/automation changes invalidate incompatible custom labels.
            $query = "SELECT s.code, s.native_status FROM glpi_plugin_poloniitsm_ticketstatuses ts "
                . "JOIN glpi_plugin_poloniitsm_statuses s ON s.id=ts.statuses_id "
                . "WHERE ts.tickets_id=$ticketId LIMIT 1";
            $res = $DB->doQuery($query);
            if ($res && ($r = $DB->fetchAssoc($res))) {
                $expected = self::nativeFor((string) $r['code'], $native);
                if ($expected !== $native) {
                    $DB->doQuery("DELETE FROM glpi_plugin_poloniitsm_ticketstatuses WHERE tickets_id=$ticketId");
                }
            }
            return;
        }
        $expected = self::nativeFor($choice, $native);
        if ($expected !== $native) {
            return;
        }
        $code = $DB->escape($choice);
        $res = $DB->doQuery("SELECT id FROM glpi_plugin_poloniitsm_statuses "
            . "WHERE code='$code' AND is_active=1 LIMIT 1");
        if (!$res || !($record = $DB->fetchAssoc($res))) {
            return;
        }
        $statusId = (int) $record['id'];
        $editor = (int) Session::getLoginUserID();
        $sql = "INSERT INTO glpi_plugin_poloniitsm_ticketstatuses (tickets_id,statuses_id,users_id_editor,comment) "
            . "VALUES ($ticketId,$statusId,$editor,'Gravado na ficha do chamado') "
            . "ON DUPLICATE KEY UPDATE statuses_id=VALUES(statuses_id), users_id_editor=VALUES(users_id_editor), "
            . "date_mod=CURRENT_TIMESTAMP";
        if (!$DB->doQuery($sql)) {
            error_log("Poloni ITSM: failed to save status for ticket $ticketId");
        }
    }
}
