<?php
define('READ',1);
define('CREATE',2);
class Session {
 static function getLoginUserID(){return 5;}
 static function getCurrentInterface(){return 'helpdesk';}
 static function haveRightsOr(...$args){return true;}
 static function haveRight(...$args){return true;}
}
class Ticket {const READMY=1;}
require __DIR__.'/../plugins/poloniitsm/poloni-self.php';
$_SESSION['glpiactiveprofile']['name']='Self-Service';
assert(count(poloni_ss_menu([])['assistance']['content'])===3);
$_SESSION['glpiactiveprofile']['name']='Technician';
assert(poloni_ss_menu(['x'])===['x']);
$q=(object)['input'=>['mode'=>'mailing','itemtype'=>'ProjectTask',
'name'=>'[GLPI] Atualização de uma tarefa de projeto Inovação tecnológica & automação de processos',
'body_html'=>'<p>Teste</p><br><br>-- <br>SIGNATURE<br>Automaticamente gerado por Poloni<br><br></body></html>',
'body_text'=>"Teste\n\n-- \nSIGNATURE\nAutomaticamente gerado por Poloni\n\n"]];
poloni_ss_mail($q);
assert($q->input['name']==='[GLPI] Atualização de uma tarefa de projeto: Inovação tecnológica & automação de processos - GTI Poloni');
foreach (['body_text','body_html'] as $f) {
 assert(str_contains($q->input[$f],'Não responda e-mail gerado automaticamente pela ferramenta GLPI da Poloni'));
 assert(!str_contains($q->input[$f],'SIGNATURE'));
}
$old=$q->input;
poloni_ss_mail($q);
assert($old===$q->input);
echo "TESTE_OK\n";

