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
}
