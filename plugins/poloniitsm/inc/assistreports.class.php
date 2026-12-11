<?php
/** Poloni ITSM: Assistance reports menu. */
class PluginPoloniitsmAssistreports extends CommonGLPI
{
    public static function getMenuName($nb = 0) { return 'Relatórios Poloni'; }
    public static function canView(): bool { return Session::haveRight('ticket', READ); }
    public static function getMenuContent(): array
    {
        if (!self::canView()) return [];
        $base = '/plugins/poloniitsm/front/';
        return [
            'title' => 'Relatórios Poloni', 'page' => '/plugins/poloniitsm/front/relatorios_assistencia.php',
            'icon' => 'ti ti-chart-bar',
            'options' => [
                'chamados' => ['title' => 'Relatório de Chamados', 'page' => $base . 'chamados_atendentes.php'],
                'consolidado' => ['title' => 'Gestão de Projetos por Atendente', 'page' => $base . 'atendentes_projetos_chamados.php'],
            ],
        ];
    }
}
