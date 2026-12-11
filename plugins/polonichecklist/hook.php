<?php
function plugin_polonichecklist_install() {
    global $DB;
    if (!$DB->tableExists('glpi_plugin_polonichecklist_items')) {
        $sql = "CREATE TABLE `glpi_plugin_polonichecklist_items` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `projecttasks_id` int unsigned NOT NULL,
            `name` varchar(255) NOT NULL,
            `sort_order` int NOT NULL DEFAULT 0,
            `is_done` tinyint NOT NULL DEFAULT 0,
            `users_id_done` int unsigned NOT NULL DEFAULT 0,
            `date_done` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `projecttasks_id` (`projecttasks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if (!$DB->doQuery($sql)) { return false; }
    }
    return true;
}
function plugin_polonichecklist_uninstall() {
    // Preservar dados em caso de desativacao/desinstalacao. Exclusao manual sob aprovacao.
    return true;
}
