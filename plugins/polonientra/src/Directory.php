<?php
namespace GlpiPlugin\Polonientra;

final class Directory
{
    public const SOURCE = 2700365;
    public static function members(): array
    {
        $path = GLPI_CONFIG_DIR . '/polonientra-users.json';
        if (!is_file($path) || filemtime($path)<time()-1800) {
            throw new \RuntimeException();
        }
        $users = [];
        foreach (json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR) as $row) {
            $id = strtolower($row['oid'] ?? '');
            $mail = strtolower(trim($row['email'] ?? ''));
            if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)
                || !filter_var($row['login'],FILTER_VALIDATE_EMAIL) || !filter_var($mail,FILTER_VALIDATE_EMAIL) || !str_ends_with($mail,'@trpoloni.com.br')) {
                continue;
            }
            $name = preg_split('/\s+/u',trim($row['label'] ?? ''),2);
            $users[$id] = ['name'=>$id,'login'=>$row['login'],'email'=>$mail,
                'firstname'=>$name[0] ?? '', 'realname'=>$name[1] ?? ''];
        }
        if (!$users) {
            throw new \RuntimeException();
        }
        return $users;
    }

    // Only accept the object ID returned by Graph /me after the code exchange.
    public static function resolveUser(\User $user, string $oid): bool
    {
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $oid)) {
            return false;
        }
        $file = GLPI_CONFIG_DIR . '/polonientra-links.json';
        $links = is_readable($file) ? json_decode(file_get_contents($file),true,5) : [];
        if (!is_array($links)) {
            return false;
        }
        $active = ['is_active'=>1,'is_deleted'=>0];
        if (!array_key_exists($oid,$links)) {
            return $user->getFromDBByCrit($active + ['name'=>$oid,
                'authtype'=>\Auth::EXTERNAL,'auths_id'=>self::SOURCE]);
        }
        $link = $links[$oid];
        if (empty($link['id']) || empty($link['login']) || empty($link['email'])
            || countElementsInTable('glpi_users',['name'=>$oid])) {
            return false;
        }
        return $user->getFromDBByCrit($active + ['id'=>(int)$link['id'],'name'=>$link['login'],
            'authtype'=>\Auth::DB_GLPI,'auths_id'=>0])
            && strtolower((string)$user->getDefaultEmail()) === $link['email'];
    }
}
