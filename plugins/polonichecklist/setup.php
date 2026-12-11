<?php
/** Poloni Checklist universal para tarefas de projeto GLPI 12. */
define('PLUGIN_POLONICHECKLIST_VERSION', '0.1.0');
function plugin_init_polonichecklist() {
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['polonichecklist'] = true;
    require_once __DIR__ . '/src/ChecklistTab.php';
    \Plugin::registerClass(\GlpiPlugin\Polonichecklist\ChecklistTab::class, [
        'addtabon' => [\ProjectTask::class],
    ]);
    require_once __DIR__ . '/src/TicketChecklistTab.php';
    \Plugin::registerClass(
        \GlpiPlugin\Polonichecklist\TicketChecklistTab::class,
        ['addtabon' => [\Ticket::class]]
    );
}
function plugin_version_polonichecklist() {
    return [
        'name' => 'Poloni Checklist', 'version' => PLUGIN_POLONICHECKLIST_VERSION,
        'author' => 'Transportes Poloni', 'license' => 'GPLv3+',
        'homepage' => '', 'requirements' => ['glpi' => ['min' => '12.0.0','max' => '12.99.99']],
    ];
}
function plugin_polonichecklist_check_prerequisites() {
    return version_compare(GLPI_VERSION, '12.0.0', '>=') && version_compare(GLPI_VERSION, '13.0.0', '<');
}
function plugin_polonichecklist_check_config($verbose = false) { return true; }
