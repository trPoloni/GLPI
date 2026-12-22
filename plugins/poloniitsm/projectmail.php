<?php
// Expand a task's native team target with project participants in the same recipient list.
function plugin_poloniitsm_project_mail($target): void {
    global $DB;
    if (!($target instanceof NotificationTargetProjectTask)
        || (int)($target->data['type'] ?? 0) !== Notification::USER_TYPE
        || (int)($target->data['items_id'] ?? 0) !== Notification::TEAM_USER
        || !in_array($target->raiseevent, ['new','update','delete','assign'], true)) {
        return;
    }
    $id = (int)($target->obj->fields['projects_id'] ?? 0);
    $project = new Project();
    if (!$id || !$project->getFromDB($id)) return;
    $users = [(int)$project->fields['users_id'] => true];
    $groups = [(int)$project->fields['groups_id'] => true];
    foreach ($DB->request(['FROM'=>'glpi_projectteams','WHERE'=>['projects_id'=>$id]]) as $member) {
        if ($member['itemtype'] === User::class) $users[(int)$member['items_id']] = true;
        if ($member['itemtype'] === Group::class) $groups[(int)$member['items_id']] = true;
    }
    foreach (array_keys($groups) as $group) if ($group>0) $target->addForGroup(0,$group);
    $user = new User();
    foreach (array_keys($users) as $uid) {
        if ($uid>0 && $user->getFromDB($uid) && $user->fields['is_active'] && !$user->fields['is_deleted']) {
            $target->addToRecipientsList(['users_id'=>$uid,'language'=>$user->fields['language']]);
        }
    }
}

