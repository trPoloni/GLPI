<?php
namespace Glpi\Controller { class AbstractController {} }
namespace Symfony\Component\HttpFoundation {
    class Response { function __construct(public $body, public $status=200, $headers=[]) {} }
    class RedirectResponse extends Response {}
    class Request {
        public $request;
        function __construct(private array $data){$this->request=$this;}
        function isMethod($m){return $m==='POST';}
        function getInt($key,$default=0){return (int)($this->data[$key]??$default);}
        function getString($key){return $this->data[$key]??'';}
        function has($key){return isset($this->data[$key]);}
        function all($key){return $this->data[$key];}
    }
}
namespace {
    require __DIR__.'/../plugins/poloniitsm/src/Controller/NovoChamadoController.php';
    require __DIR__.'/../plugins/poloniitsm/poloni-self.php';
    const CREATE=2;
    class Session {
        static function getLoginUserID(){return 34;}
        static function getCurrentInterface(){return 'helpdesk';}
        static function haveRight(...$args){return true;}
        static function getNewCSRFToken(){return 'fixture';}
    }
    class Ticket {
        const INCIDENT_TYPE=1, DEMAND_TYPE=2, INCOMING=1;
        static $saved;
        static function getTypes(){return [1=>'Incidente',2=>'Requisição'];}
        static function getFormURL(){return '/front/ticket.form.php';}
        function can(...$args){return true;}
        function add($input){self::$saved=$input;return 88;}
    }
    class Html {
        static function helpHeader(...$args){}
        static function helpFooter(){}
        static function textarea($opts){assert($opts['enable_fileupload']);}
        static function convDateTime($v){return $v;}
    }
    class Dropdown {static function getDropdownName(...$args){return 'Matriz';}}
    function getUserName($id){return 'Teste';}
    function getEntitiesRestrictCriteria($table,$field,$entity,$recursive){assert($entity===6);return [];}
    $DB=new class {
        function request($q){
            if($q['FROM']==='glpi_profiles_users') return [['entities_id'=>6]];
            if($q['FROM']==='glpi_users') return [['id'=>17,'firstname'=>'Ana','realname'=>'Silva']];
            return [['id'=>9,'users_id'=>17,'completename'=>'Rede','is_incident'=>1,'is_request'=>0]];
        }
    };
    $_SESSION=['glpiactiveprofile'=>['name'=>'Self-Service','id'=>1],'glpiactive_entity'=>6,'glpiactiveentities'=>[6]];
    $c=new \GlpiPlugin\Poloniitsm\Controller\NovoChamadoController();
    $send=fn($data)=>$c->index(new \Symfony\Component\HttpFoundation\Request($data));
    $base=['name'=>'Teste','content'=>'Descrição','entities_id'=>99,'status'=>5,'_users_id_requester'=>66,'_users_id_assign'=>77];
    foreach ([[],['itilcategories_id'=>88],['itilcategories_id'=>9,'type'=>2]] as $extra) {
        $r=$send($base+$extra);
        assert(str_contains($r->body,'categoria válida'));
        assert(str_contains($r->body,'data-tech="Ana Silva"'));
        assert(Ticket::$saved===null);
    }
    $ok=$base+['itilcategories_id'=>9];
    assert($send($ok+['_filename'=>['../foo']])->status===400);
    $r=$send($ok+['_filename'=>['file.png']]);
    assert($r->status===303 && Ticket::$saved['_filename']===['file.png']);
    assert(Ticket::$saved['entities_id']===6 && Ticket::$saved['status']===1);
    assert(Ticket::$saved['_users_id_requester']===34 && !isset(Ticket::$saved['_users_id_assign']));
    $_SESSION['glpiactiveentities']=[99];
    assert($send($ok)->status===403);
    $_SESSION['glpiactiveprofile']['name']='Technician';
    assert($send($ok)->status===403);
    echo "SELF_CREATE_OK\n";
}
