<?php
namespace GlpiPlugin\Poloniitsm\Controller;

use Glpi\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;

final class MeusRelatoriosController extends AbstractController
{
    #[\Glpi\Security\Attribute\SecurityStrategy(\Glpi\Http\Firewall::STRATEGY_HELPDESK_ACCESS)]
    #[Route('front/meus-relatorios', name: 'poloniitsm_meus_relatorios', methods: ['GET'])]
    public function index(Request $request): Response
    {
        global $DB;
        if (!poloni_ss_active() || !\Session::haveRightsOr('ticket',[READ,\Ticket::READMY])) {
            return new Response('Acesso restrito.',403);
        }
        $uid=(int)\Session::getLoginUserID();
        $month=$request->query->get('mes',date('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month)) return new Response('Mês inválido',400);
        $from=new \DateTimeImmutable($month.'-01');
        $to=$from->modify('+1 month');
        $rows=[];
        $counts=[];
        $ticket=new \Ticket();
        foreach ($DB->request([
            'SELECT'=>['glpi_tickets.id','glpi_tickets.name','glpi_tickets.date','glpi_tickets.status'],
            'FROM'=>'glpi_tickets',
            'INNER JOIN'=>['glpi_tickets_users'=>['ON'=>['glpi_tickets_users'=>'tickets_id','glpi_tickets'=>'id']]],
            'WHERE'=>['glpi_tickets_users.users_id'=>$uid,'glpi_tickets_users.type'=>\CommonITILActor::REQUESTER,
                'glpi_tickets.is_deleted'=>0,'glpi_tickets.entities_id'=>array_map('intval',array_values($_SESSION['glpiactiveentities'] ?? [])),
                ['glpi_tickets.date'=>['>=',$from->format('Y-m-d')]],['glpi_tickets.date'=>['<',$to->format('Y-m-d')]]],
            'ORDER'=>['glpi_tickets.date DESC']
        ]) as $row) {
            $id=(int)$row['id'];
            if (isset($rows[$id]) || !$ticket->can($id,READ)) continue;
            $state=\Ticket::getStatus((int)$row['status']);
            $counts[$state]=($counts[$state] ?? 0)+1;
            $rows[$id]=[$row['date'],$row['name'],$state];
        }
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        ob_start();
        \Html::helpHeader('Relatórios Poloni','assistance','reports');
        echo '<main class="container py-3"><h1>Relatórios Poloni</h1><p>Chamados abertos no mês em que você é requerente.</p>
          <form class="d-print-none d-flex gap-2 flex-wrap mb-3"><label>Mês de abertura
          <input type="month" name="mes" required value="'.$e($month).'"></label>
          <button class="btn btn-primary">Consultar</button><button type="button" class="btn" id="poloni-print">Imprimir / Salvar PDF</button></form>
          <p><strong>Total de chamados: '.count($rows).'</strong></p>';
        foreach ($counts as $status=>$total) echo '<span class="me-3">'.$e($status).' ('.$total.')</span>';
        echo '<div class="table-responsive"><table class="table"><thead><tr><th>Nº</th><th>Abertura</th><th>Chamado</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $id=>[$dt,$title,$status]) {
            echo '<tr><td>'.$id.'</td><td>'.$e(\Html::convDateTime($dt)).'</td><td><a href="'.$e(\Ticket::getFormURL()).'?id='.$id.'">'.$e($title).'</a></td><td>'.$e($status).'</td></tr>';
        }
        echo '</tbody></table></div></main>';
        \Html::helpFooter();
        return new Response(ob_get_clean(),200,['Cache-Control'=>'private, no-store']);
    }
}

