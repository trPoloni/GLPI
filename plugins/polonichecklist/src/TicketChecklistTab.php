<?php
namespace GlpiPlugin\Polonichecklist;

class TicketChecklistTab extends \CommonDBTM
{
    public static function getTypeName($nb = 0)
    {
        return 'Checklist';
    }

    public function getTabNameForItem(\CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof \Ticket || !$item->getID()) {
            return '';
        }
        return 'Checklist';
    }

    public static function displayTabContentForItem(
        \CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ) {
        if (!$item instanceof \Ticket || !$item->getID()) {
            return false;
        }

        $id = (int)$item->getID();
        $url = '/plugins/polonichecklist/front/ticketchecklist.php?ticket_id=' . $id;

        echo '<iframe title="Checklist do chamado" src="'
           . htmlspecialchars($url, ENT_QUOTES, 'UTF-8')
           . '" style="width:100%;min-height:550px;border:0;background:transparent"'
           . ' loading="lazy"></iframe>';

        return true;
    }
}
