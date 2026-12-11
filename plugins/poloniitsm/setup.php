<?php

define('PLUGIN_POLONIITSM_VERSION', '0.1.0');

function plugin_init_poloniitsm()
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['poloniitsm'] = true;
    // POLONI_THEME_TOGGLE_V1
    $PLUGIN_HOOKS['add_css']['poloniitsm'][] = 'css/poloni-dark.css';
    $PLUGIN_HOOKS['add_javascript']['poloniitsm'][] = 'js/poloni-dark.js';


    // POLONI_STATUS_UNIFICADO_PILOTO_V93
    require_once __DIR__ . '/inc/statussync.class.php';
    $PLUGIN_HOOKS['add_javascript']['poloniitsm'][] = 'js/status-unificado-v93c.js';
    $PLUGIN_HOOKS['pre_item_add']['poloniitsm'][Ticket::class] = [PluginPoloniitsmStatussync::class, 'beforeAdd'];
    $PLUGIN_HOOKS['item_add']['poloniitsm'][Ticket::class] = [PluginPoloniitsmStatussync::class, 'afterAdd'];
    $PLUGIN_HOOKS['pre_item_update']['poloniitsm'][Ticket::class] = [PluginPoloniitsmStatussync::class, 'beforeUpdate'];
    $PLUGIN_HOOKS['item_update']['poloniitsm'][Ticket::class] = [PluginPoloniitsmStatussync::class, 'afterUpdate'];


    // POLONI_STATUS_V92_TAB
    require_once __DIR__ . '/inc/ticketstatus.class.php';
    Plugin::registerClass(PluginPoloniitsmTicketstatus::class, ['addtabon' => [Ticket::class]]);


    // Menu do relatorio operacional.
    if (Session::haveRight('ticket', READ)) {
        require_once __DIR__ . '/inc/report.class.php';
        $PLUGIN_HOOKS['menu_toadd']['poloniitsm'] = [
            'tools' => PluginPoloniitsmReport::class
        ];
    }


    // Apenas paginas autenticadas: preserva o login.
    $PLUGIN_HOOKS['add_css']['poloniitsm'][] =
        'css/poloni-3d-v05.css';
    $PLUGIN_HOOKS['add_css']['poloniitsm'][] = 'css/consultation-grid-poloni-v2.css';
    $PLUGIN_HOOKS['add_css']['poloniitsm'][] = 'css/forms-poloni-3d.css';
    $PLUGIN_HOOKS['add_css']['poloniitsm'][] = 'css/status-poloni-v82.css';
    $PLUGIN_HOOKS['add_css_anonymous_page']['poloniitsm'] = 'css/login-poloni.css';


    // POLONI_RELATORIOS_MENUS_V5
    // Dois menus nativos, preservando os demais hooks do plugin.
    global $PLUGIN_HOOKS;
    require_once __DIR__ . '/inc/assistreports.class.php';
    require_once __DIR__ . '/inc/toolreports.class.php';
    $PLUGIN_HOOKS['menu_toadd']['poloniitsm'] = array_merge(
        $PLUGIN_HOOKS['menu_toadd']['poloniitsm'] ?? [],
        [
            'helpdesk' => PluginPoloniitsmAssistreports::class,
            'tools' => PluginPoloniitsmToolreports::class,
        ]
    );
    // FIM_POLONI_RELATORIOS_MENUS_V5
}

function plugin_version_poloniitsm()
{
    return [
        'name'    => 'Poloni ITSM',
        'version' => PLUGIN_POLONIITSM_VERSION,
        'author'  => 'TI - Poloni',
        'license' => 'GPLv3',
        'requirements' => [
            'glpi' => [
                'min' => '12.0.0',
                'max' => '13.0.0'
            ]
        ]
    ];
}

function plugin_poloniitsm_check_prerequisites()
{
    return version_compare(GLPI_VERSION, '12.0.0', '>=')
        && version_compare(GLPI_VERSION, '13.0.0', '<');
}

function plugin_poloniitsm_check_config($verbose = false)
{
    return true;
}
