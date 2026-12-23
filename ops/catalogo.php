<?php
// Run only from the GLPI CLI container with the validated Poloni catalogue.
if (PHP_SAPI !== 'cli') exit(1);
require 'vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
global $DB;
function checkCatalog($ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
function records(string $sql):array {
    global $DB;
    return $DB->doQuery($sql)->fetch_all(MYSQLI_ASSOC);
}
$source=json_decode(file_get_contents(getenv('CAT_FILE')),true,512,JSON_THROW_ON_ERROR);
checkCatalog(count($source)===191,'Catálogo incompleto');
$team=[8=>'jonatha.viana',9=>'thais.couto',10=>'fabio.vieira',11=>'charles.lopes',12=>'isis.goncalves',13=>'luis.gustavo',15=>'Mondini'];
$ids=implode(',',array_keys($team));
$queries=[
 'categories'=>'SELECT * FROM glpi_itilcategories ORDER BY id',
 'roles'=>"SELECT * FROM glpi_profiles_users WHERE users_id IN ($ids)",
 'defaults'=>"SELECT id,profiles_id FROM glpi_users WHERE id IN ($ids)",
 'entities'=>'SELECT id,auto_assign_mode FROM glpi_entities'
];
$snapshot=[];
foreach ($queries as $k=>$q) $snapshot[$k]=records($q);
if(getenv('CAT_MODE')==='backup'){
    echo json_encode($snapshot,JSON_THROW_ON_ERROR);
    exit;
}
checkCatalog(getenv('CAT_MODE')==='apply' && hash_equals(getenv('CAT_HASH'),hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))),'Backup divergente');
checkCatalog(count(records("SELECT id FROM glpi_profiles WHERE id=6 AND name='Technician'"))===1,'Perfil inesperado');
$DB->beginTransaction();
try {
    $existing=records('SELECT * FROM glpi_itilcategories ORDER BY id FOR UPDATE');
    checkCatalog($existing===$snapshot['categories'],'Alteração simultânea');
    $known=[];
    foreach($existing as $cat){
        $code=$cat['code'] ?: ((int)$cat['id']===1 && $cat['name']==='TI'?'TI':'');
        if(isset($source[$code])){
            checkCatalog(!isset($known[$code]) && (int)$cat['entities_id']===0 && ($cat['name']===$source[$code][0]),"Conflito $code");
            $known[$code]=(int)$cat['id'];
        } else {
            checkCatalog((int)$cat['id']<=62 && (int)$cat['entities_id']===0,'Categoria não auditada');
            $DB->update('glpi_itilcategories',array_fill_keys(['is_helpdeskvisible','is_incident','is_request','is_problem','is_change'],0)+['ancestors_cache'=>null,'sons_cache'=>null],['id'=>$cat['id']]);
        }
    }
    checkCatalog(($known['TI']??0)===1,'Raiz TI divergente');
    foreach($team as $uid=>$login){
        $u=records("SELECT name,firstname,realname FROM glpi_users WHERE id=$uid AND is_deleted=0 AND is_active=1 FOR UPDATE");
        checkCatalog($u && ($uid===15 ? $u[0]['firstname']==='Mondini' && str_starts_with($u[0]['realname'],'Cremonini') : $u[0]['name']===$login),"Conta divergente $uid");
        $links=records("SELECT id,is_recursive,is_dynamic FROM glpi_profiles_users WHERE users_id=$uid AND profiles_id=6 AND entities_id=0 ORDER BY is_recursive DESC,is_dynamic ASC FOR UPDATE");
        if(!$links || (!$links[0]['is_recursive'] && $links[0]['is_dynamic'])){
            $DB->insert('glpi_profiles_users',['users_id'=>$uid,'profiles_id'=>6,'entities_id'=>0,'is_recursive'=>1,'is_dynamic'=>0]);
        } elseif(!$links[0]['is_recursive']){
            $DB->update('glpi_profiles_users',['is_recursive'=>1],['id'=>$links[0]['id']]);
        }
        if($uid===15) $DB->update('glpi_users',['profiles_id'=>6],['id'=>15]);
    }
    $DB->update('glpi_entities',['auto_assign_mode'=>Entity::AUTO_ASSIGN_CATEGORY_HARDWARE],['id'=>0]);
    $paths=[]; $levels=[]; $counts=[];
    foreach($source as $code=>[$name,$parent,$flags,$tech,$scope]){
        checkCatalog(($parent==='' || isset($paths[$parent])) && preg_match('/^[01]{5}$/D',$flags) && (isset($team[$tech]) || $flags==='00000'),"Dados inválidos $code");
        $paths[$code]=($parent===''?'':$paths[$parent].' > ').$name;
        $levels[$code]=($levels[$parent]??0)+1;
        $data=['code'=>$code,'name'=>$name,'completename'=>$paths[$code],'level'=>$levels[$code],
            'itilcategories_id'=>$known[$parent]??0,'entities_id'=>0,'is_recursive'=>1,'users_id'=>$tech,'groups_id'=>0,
            'comment'=>$scope,'is_helpdeskvisible'=>(int)$flags[0],'is_incident'=>(int)$flags[1],
            'is_request'=>(int)$flags[2],'is_problem'=>(int)$flags[3],'is_change'=>(int)$flags[4],
            'ancestors_cache'=>null,'sons_cache'=>null,'date_mod'=>date('Y-m-d H:i:s')];
        if(isset($known[$code])) $DB->update('glpi_itilcategories',$data,['id'=>$known[$code]]);
        else {
            $DB->insert('glpi_itilcategories',$data+['date_creation'=>date('Y-m-d H:i:s')]);
            $known[$code]=(int)$DB->insertId();
        }
    }
    $ticket=new Ticket();
    $assign=new ReflectionMethod(Ticket::class,'setTechAndGroupFromItilCategory');
    $visible=0; $checked=0;
    foreach(records('SELECT * FROM glpi_itilcategories') as $row){
        $code=$row['code'];
        $flags=implode('',array_map(fn($f)=>$row[$f],['is_helpdeskvisible','is_incident','is_request','is_problem','is_change']));
        if(!isset($source[$code])) {checkCatalog($flags==='00000','Legado ativo');continue;}
        [$name,$parent,$expected,$tech]=$source[$code];
        checkCatalog($flags===$expected && $row['completename']===$paths[$code] && (int)$row['itilcategories_id']===($known[$parent]??0) && (int)$row['users_id']===$tech && $row['is_recursive'],"Falha $code");
        $checked++;
        $visible+=(int)$flags[0];
        if($tech){
            $input=$assign->invoke($ticket,['itilcategories_id'=>(int)$row['id'],'entities_id'=>2]);
            checkCatalog((int)($input['_users_id_assign']??0)===$tech,"Atribuição $code");
            $counts[$tech]=($counts[$tech]??0)+1;
        }
    }
    checkCatalog($checked===191 && $visible===25 && count($counts)===7,'Totais divergentes');
    checkCatalog(count(records("SELECT DISTINCT users_id FROM glpi_profiles_users WHERE users_id IN ($ids) AND profiles_id=6 AND entities_id=0 AND is_recursive=1"))===7,'Abrangência incompleta');
    foreach ($snapshot['entities'] as $e) checkCatalog((int)Entity::getUsedConfig('auto_assign_mode',(int)$e['id'])===2,'Modo de atribuição divergente');
    $DB->commit();
    echo "CATALOGO_OK registros=$checked visiveis=$visible tecnicos=7 rotas=".json_encode($counts)."\n";
} catch(Throwable $ex){
    $DB->rollBack();
    file_put_contents("php://stderr",'Revertido: '.$ex->getMessage().' linha '.$ex->getLine().PHP_EOL);
    exit(1);
}
