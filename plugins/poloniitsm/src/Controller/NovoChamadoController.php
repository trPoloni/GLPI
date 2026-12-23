<?php
namespace GlpiPlugin\Poloniitsm\Controller;

use Glpi\Controller\AbstractController;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse};
use Symfony\Component\Routing\Attribute\Route;
use Session;
use Ticket;
use Html;

final class NovoChamadoController extends AbstractController
{
    private function entity(int $uid): ?int
    {
        global $DB;
        $active = (int)($_SESSION['glpiactive_entity'] ?? -1);
        $allowed = array_map('intval', array_values($_SESSION['glpiactiveentities'] ?? []));
        $ids = [];
        foreach ($DB->request(['SELECT'=>['entities_id'], 'FROM'=>'glpi_profiles_users',
            'WHERE'=>['users_id'=>$uid,'profiles_id'=>(int)$_SESSION['glpiactiveprofile']['id']]]) as $row) {
            $id = (int)$row['entities_id'];
            if (in_array($id,$allowed,true)) $ids[$id] = $id;
        }
        return $ids[$active] ?? (count($ids) === 1 ? reset($ids) : null);
    }

    #[SecurityStrategy(Firewall::STRATEGY_HELPDESK_ACCESS)]
    #[Route('front/novo-chamado', name:'poloniitsm_novo_chamado', methods:['GET','POST'])]
    public function index(Request $request): Response
    {
        global $DB;
        if (!poloni_ss_active() || !Session::haveRight('ticket', CREATE)) {
            return new Response('Acesso restrito.',403);
        }
        $uid = (int)Session::getLoginUserID();
        $entity = $this->entity($uid);
        if ($entity === null) return new Response('Confira a entidade vinculada ao seu perfil com a TI.',403);
        $types = Ticket::getTypes();
        $categories = [];
        foreach ($DB->request(['SELECT'=>['id','completename','users_id','is_incident','is_request'],
            'FROM'=>'glpi_itilcategories','WHERE'=>['is_helpdeskvisible'=>1,
            'OR'=>['is_incident'=>1,'is_request'=>1],
            getEntitiesRestrictCriteria('glpi_itilcategories','entities_id',$entity,true)],
            'ORDER'=>['completename ASC']]) as $row) {
            $categories[(int)$row['id']] = $row;
        }
        $post = $request->request;
        $type = $post->getInt('type',Ticket::INCIDENT_TYPE);
        $cat = $post->getInt('itilcategories_id');
        $title = trim($post->getString('name'));
        $content = $post->getString('content');
        $error = '';
        if ($request->isMethod('POST')) {
            $flag = $type === Ticket::INCIDENT_TYPE ? 'is_incident' : 'is_request';
            if (!isset($types[$type]) || empty($categories[$cat][$flag])) {
                $error = 'Selecione uma categoria válida para o tipo de chamado.';
            } elseif ($title === '' || mb_strlen($title)>255 || trim(strip_tags($content)) === '') {
                $error = 'Informe o título e a descrição do chamado.';
            } else {
                $input = ['name'=>$title,'content'=>$content,'type'=>$type,'itilcategories_id'=>$cat,
                    'entities_id'=>$entity,'status'=>Ticket::INCOMING,'_users_id_requester'=>$uid,
                    '_skip_auto_assign'=>false];
                foreach (['_filename','_prefix_filename','_tag_filename'] as $key) {
                    if (!$post->has($key)) continue;
                    foreach ($post->all($key) as $i=>$file) {
                        if (!is_string($file) || strpbrk($file,"/\\\0") !== false || $file==='..') {
                            return new Response('Anexo inválido.',400);
                        }
                        $input[$key][$i]=$file;
                    }
                }
                $ticket = new Ticket();
                if (!$ticket->can(-1,CREATE,$input)) return new Response('Acesso restrito.',403);
                if ($id = $ticket->add($input)) {
                    return new RedirectResponse(Ticket::getFormURL().'?id='.(int)$id,303);
                }
                $error = 'O GLPI não criou o chamado. Confira os campos e os anexos.';
            }
        }
        $names = [];
        $ids = array_values(array_unique(array_filter(array_column($categories,'users_id'))));
        if ($ids) {
            foreach ($DB->request(['FROM'=>'glpi_users','SELECT'=>['id','firstname','realname'],
                'WHERE'=>['id'=>$ids,'is_active'=>1,'is_deleted'=>0]]) as $user) {
                $names[(int)$user['id']] = trim($user['firstname'].' '.$user['realname']);
            }
        }
        $e = static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        ob_start();
        Html::helpHeader('Criar Chamado','assistance','create');
        ?>
        <main class="container-xl py-3">
          <h1 class="h2 mb-3">Criar Chamado</h1>
          <?php if ($error): ?><div role="alert" class="alert alert-danger"><?= $e($error) ?></div><?php endif ?>
          <form method="post" enctype="multipart/form-data" id="poloni-create">
            <input type="hidden" name="_glpi_csrf_token" value="<?= $e(Session::getNewCSRFToken()) ?>">
            <div class="row g-3">
              <div class="col-lg-8"><div class="card card-body bg-blue-lt">
                <label class="form-label required" for="p-title">Título</label>
                <input id="p-title" required maxlength="255" class="form-control mb-3" name="name" value="<?= $e($title) ?>">
                <label class="form-label required" for="p-content">Descrição</label>
                <?php Html::textarea(['name'=>'content','editor_id'=>'p-content','value'=>$content,
                    'enable_richtext'=>true,'enable_fileupload'=>true,'rows'=>12]); ?>
              </div></div>
              <div class="col-lg-4"><div class="card card-body">
                <?php $fixed = static function($label,$value) use ($e) {
                    echo '<label class="form-label mb-3">'.$e($label).'<input class="form-control mt-1" readonly value="'.$e($value).'"></label>';
                };
                $fixed('Entidade',\Dropdown::getDropdownName('glpi_entities',$entity));
                $fixed('Data de abertura',Html::convDateTime($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'))); ?>
                <label class="form-label" for="p-type">Tipo</label>
                <select class="form-select mb-3" name="type" id="p-type" required>
                <?php foreach ($types as $key=>$label): ?>
                  <option value="<?= (int)$key ?>" <?= $type==$key?'selected':'' ?>><?= $e($label) ?></option>
                <?php endforeach ?>
                </select>
                <label class="form-label required" for="p-cat">Categoria</label>
                <select class="form-select mb-3" name="itilcategories_id" id="p-cat" required>
                  <option value="">Selecione a categoria</option>
                  <?php foreach ($categories as $key=>$row): ?>
                  <option value="<?= $key ?>" data-tech="<?= $e($names[(int)$row['users_id']] ?? '') ?>" data-types="<?= ($row['is_incident']?Ticket::INCIDENT_TYPE:'').' '.($row['is_request']?Ticket::DEMAND_TYPE:'') ?>" <?= $cat===$key?'selected':'' ?>><?= $e($row['completename']) ?></option>
                  <?php endforeach ?>
                </select>
                <?php $fixed('Status','Novo'); $fixed('Requerente',getUserName($uid)); ?>
                <label class="form-label mb-3" for="p-tech">Atribuído
                  <input id="p-tech" class="form-control mt-1" readonly placeholder="Selecione uma categoria"
                    value="<?= $e($names[(int)($categories[$cat]['users_id'] ?? 0)] ?? '') ?>">
                </label>
                <button class="btn btn-primary" type="submit">Criar Chamado</button>
              </div></div>
            </div>
          </form>
        </main>
        <?php
        Html::helpFooter();
        return new Response(ob_get_clean(),200,['Cache-Control'=>'private, no-store']);
    }
}
