<?php
/** Guia de situacoes de negocio no formulario GLPI Ticket. */
class PluginPoloniitsmTicketstatus extends CommonGLPI
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        // POLONI_SUPERADMIN_TAB_V1: acesso por perfil ativo, nao por CSS.
        if ((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0) !== 4) {
            return '';
        }

        if ($item instanceof Ticket && !$withtemplate && $item->can((int)$item->getID(), READ)) {
            return 'Situacao Poloni';
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // POLONI_SUPERADMIN_TAB_V1: acesso por perfil ativo, nao por CSS.
        if ((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0) !== 4) {
            return false;
        }

        if (!$item instanceof Ticket || !$item->can((int)$item->getID(), READ)) {
            return false;
        }
        global $CFG_GLPI;
        $id = (int) $item->getID();
        $url = htmlspecialchars($CFG_GLPI['root_doc'] . '/plugins/poloniitsm/front/situacao_chamado.php?id=' . $id, ENT_QUOTES, 'UTF-8');
        echo '<div class="p-3"><h3>Situacao Poloni</h3><p>Classificacao de negocio com sete situacoes e cores padronizadas.</p>';
        echo '<a class="btn btn-primary" href="' . $url . '">Consultar / alterar situacao</a></div>';
        return true;
    }
}
