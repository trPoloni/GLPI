<?php

class PluginPoloniitsmReport extends CommonGLPI
{
    public static function getMenuName($nb = 0)
    {
        return 'Chamados por Atendente';
    }

    public static function getMenuContent()
    {
        $url = '/plugins/poloniitsm/front/chamados_atendentes.php';

        return [
            'title' => self::getMenuName(),
            'page'  => $url,
            'icon'  => 'ti ti-chart-bar'
        ];
    }
}
