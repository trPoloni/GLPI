<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/inc/includes.php';
if (!Session::haveRight('ticket', READ)) {
    Html::displayRightError();
    exit;
}
Html::header('Relatórios Poloni — Assistência', $_SERVER['PHP_SELF'], 'helpdesk');
echo '<div class="container-fluid mt-4 mb-5">';
echo '<h2 class="mb-3">Relatórios Poloni — Assistência</h2>';
echo '<p class="text-muted">Selecione o relatório que deseja consultar.</p>';
echo <<<'POLONI_CARDS_HTML_V7'
<style id="poloni-reports-theme-v7">
.poloni-report-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:20px;margin:24px 0}
.poloni-report-grid .poloni-report-card{position:relative;display:flex;flex-direction:column;min-height:195px;padding:24px 24px 20px;border:1px solid rgba(25,44,76,.12);border-radius:20px;overflow:hidden;text-decoration:none!important;isolation:isolate;box-shadow:0 14px 30px rgba(21,38,72,.15),0 3px 7px rgba(21,38,72,.09),inset 0 1px 0 rgba(255,255,255,.6);transition:transform .22s ease,box-shadow .22s ease,filter .22s ease}
.poloni-report-grid .poloni-report-card:hover,.poloni-report-grid .poloni-report-card:focus-visible{transform:translateY(-6px);box-shadow:0 23px 42px rgba(21,38,72,.22),0 8px 18px rgba(21,38,72,.12),inset 0 1px 0 rgba(255,255,255,.75);filter:saturate(1.06)}
.poloni-report-grid .poloni-report-card:focus-visible{outline:3px solid #ed9626;outline-offset:3px}
.poloni-report-grid .poloni-report-card::before{content:"";position:absolute;inset:0;background:radial-gradient(ellipse at 90% 3%,rgba(255,255,255,.38),transparent 55%);z-index:-1;pointer-events:none}
.poloni-report-grid .poloni-report-card::after{content:"";position:absolute;right:-30px;bottom:-44px;width:150px;height:150px;border:18px solid rgba(255,255,255,.13);border-radius:50%;z-index:-1;pointer-events:none}
.poloni-report-grid .poloni-report-card__icon{display:inline-flex;align-items:center;justify-content:center;width:54px;height:54px;margin-bottom:16px;border-radius:15px;font-size:25px;background:rgba(255,255,255,.23);box-shadow:inset 0 1px 0 rgba(255,255,255,.58),0 7px 15px rgba(5,20,45,.13)}
.poloni-report-grid .poloni-report-card__title{font-size:1.16rem;font-weight:750;line-height:1.3;margin:0 0 9px}
.poloni-report-grid .poloni-report-card__desc{line-height:1.5;font-size:.94rem;opacity:.96;margin:0 0 18px}
.poloni-report-grid .poloni-report-card__action{font-weight:750;margin-top:auto;font-size:.92rem}
.poloni-report-grid .poloni-report-card__action::after{content:"  →"}
.poloni-report-grid .poloni-report-card:nth-child(4n+1){background:linear-gradient(135deg,#f5a623 0%,#f4bc63 55%,#ffe8b9 100%);color:#402907}
.poloni-report-grid .poloni-report-card:nth-child(4n+2){background:linear-gradient(135deg,#173967 0%,#285b9a 56%,#4c81c3 100%);color:#fff}
.poloni-report-grid .poloni-report-card:nth-child(4n+3){background:linear-gradient(135deg,#fff 0%,#f6f9fc 60%,#e8eef7 100%);color:#1b3454}
.poloni-report-grid .poloni-report-card:nth-child(4n+4){background:linear-gradient(135deg,#eaf0f5 0%,#dce4ec 60%,#ccd6e1 100%);color:#1c3551}
@media(prefers-reduced-motion:reduce){.poloni-report-grid .poloni-report-card{transition:none}.poloni-report-grid .poloni-report-card:hover{transform:none}}
</style>
<div class="poloni-report-grid">
<a class="poloni-report-card" href="/plugins/poloniitsm/front/chamados_atendentes.php">
<span class="poloni-report-card__icon" aria-hidden="true">▤</span>
<span class="poloni-report-card__title">Relatório de Chamados</span>
<span class="poloni-report-card__desc">Indicadores, gráficos analíticos e Kanban por atendente ou categoria.</span>
<span class="poloni-report-card__action">Abrir relatório</span>
</a>
<a class="poloni-report-card" href="/plugins/poloniitsm/front/atendentes_projetos_chamados.php">
<span class="poloni-report-card__icon" aria-hidden="true">◉</span>
<span class="poloni-report-card__title">Gestão de Projetos por Atendente</span>
<span class="poloni-report-card__desc">Visão consolidada por responsável: quantidade de projetos e chamados.</span>
<span class="poloni-report-card__action">Abrir relatório</span>
</a>
<!-- poloni-diretoria-menu-v4 -->
<a class="poloni-report-card" href="/plugins/poloniitsm/front/relatorio_diretoria.php">
  <span class="poloni-report-card__icon" aria-hidden="true">▣</span>
  <span class="poloni-report-card__title">Portfólio Estratégico — Diretoria</span>
  <span class="poloni-report-card__desc">Visão macro e micro das 6 frentes, equipes, entregas, tarefas, Kanban, gráficos, datas e PDF.</span>
  <span class="poloni-report-card__action">Abrir painel executivo</span>
</a>
</div>
POLONI_CARDS_HTML_V7;
echo '</div>';
Html::footer();
