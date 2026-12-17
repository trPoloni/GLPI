<?php
namespace GlpiPlugin\Polonientra\Controller;

use Glpi\Controller\AbstractController;
use GlpiPlugin\Polonientra\Directory;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Session;
use User;
use Auth;
use RuntimeException;
use Throwable;

final class ImportController extends AbstractController
{
    #[Route('front/import', name: 'polonientra_import', methods: ['GET','POST'])]
    public function index(Request $request): Response
    {
        global $DB;
        Session::checkRight('config', UPDATE);
        Session::checkRight('user', CREATE);
        Session::checkRight('profile', UPDATE);
        $entity = (int) Session::getActiveEntity();
        if ($entity < 0 || !Session::haveAccessToEntity($entity)) {
            return new Response('Selecione uma entidade.', 403);
        }
        $html = '<main class="container py-4"><h1>Microsoft 365</h1>';
        try {
            $auth = Directory::SOURCE;
            $users = Directory::members();
            $remaining = [];
            $created = $processed = 0;
            if ($request->isMethod('POST')) {
                $pending = $_SESSION['polonientra_pending'] ?? [];
                unset($_SESSION['polonientra_pending']);
                $batch = $request->request->getString('sync') === 'all';
                $queue = $batch ? array_keys($pending['hashes'] ?? []) : $request->request->all('ids');
                $ids = $batch ? array_slice($queue,0,20) : $queue;
                if ($batch) {
                    $remaining = array_slice($pending['hashes'] ?? [],20,null,true);
                    $created = $pending['created'] ?? 0;
                    $processed = $pending['processed'] ?? 0;
                }
                if (($batch && !$ids) && isset($pending['hashes']) && !$pending['hashes']) {
                    return $this->page($html.'<p>Nenhuma conta nova disponível. <a href="">Voltar</a></p>');
                }
                if (!$ids || count($ids)>50 || ($pending['entity'] ?? null)!==$entity
                    || ($pending['expires'] ?? 0)<time() || ($pending['auth'] ?? null)!==$auth
                    || !hash_equals($pending['nonce'] ?? '', $request->request->getString('nonce'))) {
                    throw new RuntimeException();
                }
                $processed += count($ids);
                foreach ($ids as $id) {
                    if (isset($users[$id], $pending['hashes'][$id])
                        && hash('sha256',serialize($users[$id]))===$pending['hashes'][$id]
                        && $this->create($users[$id],$entity,$auth)) {
                        ++$created;
                    }
                }
                $html .= '<p>Importados: '.$created.'. Ignorados ou com conflito: '.($processed-$created).'.</p>';
            }
            $nonce = bin2hex(random_bytes(24));
            if ($remaining) {
                $_SESSION['polonientra_pending'] = compact('entity','auth','nonce','created','processed')
                    + ['expires'=>time()+600,'hashes'=>$remaining];
                $html .= '<p>Sincronizando Microsoft 365. Restam '.count($remaining).' contas. Mantenha esta tela aberta.</p>'.
                    '<form id="poloni-next" method="post"><input type="hidden" name="_glpi_csrf_token" value="'.Session::getNewCSRFToken().'">'.
                    '<input type="hidden" name="nonce" value="'.$nonce.'"><input type="hidden" name="sync" value="all">'.
                    '<button class="btn btn-primary">Continuar sincronização</button></form>';
                return $this->page($html);
            }
            $hashes = [];
            $html .= '<p>Entidade ativa: '.htmlescape(\Dropdown::getDropdownName('glpi_entities',$entity)).
                '. Novas contas recebem Self-Service somente nesta entidade. Selecione até 50 pessoas ou sincronize todas as novas contas. Perfis existentes serão preservados.</p>'.
                '<form method="post"><input type="hidden" name="_glpi_csrf_token" value="'.Session::getNewCSRFToken().'">'.
                '<input type="hidden" name="nonce" value="'.$nonce.'">'.
                '<button id="poloni-all" class="btn btn-primary mb-3" name="sync" value="all" data-confirm="Importar todas as novas contas com Self-Service na entidade ativa?">Sincronizar todos do Microsoft 365</button>'.
                '<p>Diretório consultado em '.date('d/m/Y H:i',filemtime(GLPI_CONFIG_DIR.'/polonientra-users.json')).'. Atualização a cada 10 minutos.</p><table class="table"><thead><tr><th>Importar</th><th>Conta</th><th>Nome</th></tr></thead><tbody>';
            foreach ($users as $id=>$person) {
                $available = !$this->exists($person);
                if ($available) {
                    $hashes[$id] = hash('sha256',serialize($person));
                }
                $html .= '<tr><td>'.($available ? '<input type="checkbox" name="ids[]" value="'.$id.'">' : 'Já existe ou requer revisão').
                    '</td><td>'.htmlescape($person['login']).'</td><td>'.htmlescape($person['firstname'].' '.$person['realname']).'</td></tr>';
            }
            $_SESSION['polonientra_pending'] = compact('entity','auth','hashes','nonce') + ['expires'=>time()+600];
            $html .= '</tbody></table><button class="btn btn-primary">Importar selecionados</button></form>';
        } catch (Throwable $e) {
            $html .= '<p>Não foi possível concluir. Atualize a lista e confira a configuração da sincronização da intranet.</p>';
        }
        return $this->page($html);
    }

    private function page(string $html): Response
    {
        ob_start();
        \Html::header('Microsoft 365', '', 'config', 'plugin');
        echo $html.'</main>';
        \Html::footer();
        return new Response(ob_get_clean(),200,['Cache-Control'=>'private, no-store']);
    }

    private function exists(array $p): bool
    {
        $names = array_unique([$p['name'],$p['login'],$p['email'],explode('@',$p['login'])[0],explode('@',$p['email'])[0]]);
        return countElementsInTable('glpi_users',['name'=>array_values($names)]) > 0
            || countElementsInTable('glpi_useremails',['email'=>[$p['login'],$p['email']]]) > 0;
    }

    private function create(array $p,int $entity,int $auth): bool
    {
        global $DB;
        $DB->beginTransaction();
        try {
            if ($this->exists($p) || !countElementsInTable('glpi_profiles',['id'=>1,'name'=>'Self-Service','interface'=>'helpdesk'])) {
                throw new RuntimeException();
            }
            $user = new User();
            $id = $user->add(['name'=>$p['name'],'firstname'=>$p['firstname'],'realname'=>$p['realname'],
                '_useremails'=>[-1=>$p['email']],'_default_email'=>-1,'authtype'=>Auth::EXTERNAL,'auths_id'=>$auth,
                '_profiles_id'=>1,'_entities_id'=>$entity,'_is_recursive'=>0,'is_active'=>1]);
            if (!$id || !countElementsInTable('glpi_users',['id'=>$id,'auths_id'=>$auth,'authtype'=>Auth::EXTERNAL,'name'=>$p['name']])
                || !countElementsInTable('glpi_useremails',['users_id'=>$id,'email'=>$p['email']])
                || (int) countElementsInTable('glpi_profiles_users',['users_id'=>$id])!==1
                || !countElementsInTable('glpi_profiles_users',['users_id'=>$id,'profiles_id'=>1,'entities_id'=>$entity,'is_recursive'=>0,'is_dynamic'=>0])) {
                throw new RuntimeException();
            }
            $DB->commit();
            return true;
        } catch (Throwable $e) {
            $DB->rollBack();
            return false;
        }
    }
}

