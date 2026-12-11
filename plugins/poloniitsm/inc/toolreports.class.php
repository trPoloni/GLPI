<?php
/** Poloni ITSM: Tools reports menu. */
class PluginPoloniitsmToolreports extends CommonGLPI
{
    public static function getMenuName($nb = 0) { return 'Relatórios Poloni'; }
    public static function canView(): bool
    {
        return Session::haveRightsOr(Project::$rightname, [Project::READALL, Project::READMY]);
    }
    public static function getMenuContent(): array
    {
        if (!self::canView()) return [];
        $path = '/plugins/poloniitsm/front/projetos_atendentes.php';
        return [
            'title' => 'Relatórios Poloni', 'page' => '/plugins/poloniitsm/front/relatorios_ferramentas.php',
            'icon' => 'ti ti-chart-pie',
            'options' => ['projetos' => ['title' => 'Gestão de Projetos', 'page' => $path]],
        ];
    }
}
