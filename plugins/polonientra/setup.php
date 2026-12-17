<?php
function plugin_version_polonientra(): array
{
    return [
        'name'=>'Poloni Microsoft 365','version'=>'1.0.0',
        'author'=>'Transportes Poloni','license'=>'GPLv3+',
        'requirements'=>['glpi'=>['min'=>'12.0.0','max'=>'13.0.0']],
    ];
}

function plugin_init_polonientra(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['add_javascript']['polonientra'][] = 'js/portal-v2.js';
    $PLUGIN_HOOKS['add_javascript_anonymous_page']['polonientra'] = 'js/portal-v2.js';
    $PLUGIN_HOOKS['display_login']['polonientra'] = 'plugin_polonientra_login';
    if (Session::haveRight('config',UPDATE) && Session::haveRight('user',CREATE)
        && Session::haveRight('profile',UPDATE)) {
        $PLUGIN_HOOKS['add_javascript']['polonientra'][] = 'js/sync.js';
        $PLUGIN_HOOKS['config_page']['polonientra'] = 'front/import';
    }
}

function plugin_polonientra_login(): void
{
    echo '<a id="poloni-office" class="btn btn-primary w-100 my-2" href="/plugins/polonientra/front/login">Entrar com Microsoft 365</a>';
}
