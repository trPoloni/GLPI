# Catálogo e atendimento Poloni

O formulário Self-Service usa a categoria validada no servidor e deixa o GLPI atribuir o responsável na criação. A entidade raiz usa a estratégia categoria e depois item. As filiais herdam a configuração. O relatório pessoal permite consultar o mês sem botão de impressão ou download. A impressão do navegador continua disponível.

## Catálogo

A aba Estrutura GLPI forneceu 189 linhas. Foram adicionadas as raízes FC e MK para resolver autorreferências de FC.01 e MK.01. Em TI.03 prevalece o nome Infraestrutura de Tecnologia. Os 25 registros com Portal simplificado marcado aparecem para os usuários. Os anteriores fora da lista ficam sem flags de abertura e preservam os vínculos históricos.

Cada entrada em ops/catalogo.json guarda nome, código pai, cinco indicadores (portal, incidente, requisição, problema, mudança), ID do técnico e escopo. Os grupos sugeridos na planilha são referências. A atribuição é individual. Subcategorias usam a regra mais específica, gravada por categoria. Revise o responsável também ao criar novas categorias.

| Técnico | Códigos de origem | Total com descendentes |
|---|---|---:|
|Thais|TI.01.01, TI.01.02, TI.04.01, TI.04.02, TI.04.04, TI.06|53|
|Fabio|TI.01.03 a TI.01.06, TI.01.08|23|
|Jonatha|TI.01.07, TI.01.09, TI.01.10, TI.03.02, TI.04.05, TI.10, TI.11, TI.12, TI.12.01, TI.12.02|52|
|Isis|TI.02, TI.04.03, TI.07, TI.07.03, TI.08, FC.01|29|
|Luis Gustavo|TI.03, TI.03.01, TI.03.03, TI.03.04, TI.07.04|19|
|Charles|TI.09|9|
|Mondini|MK.01|1|

Os sete possuem Technician recursivo na raiz. Mondini mantém o vínculo Self-Service e recebe Technician como padrão. Revisar alcance antes de reaplicar em outro ambiente.

## Operação

A rotina ops/publicar-catalogo.sh recebe pela entrada padrão um tar.gz em Base64 com catalogo.php e catalogo.json de ops e os caminhos relativos ao plugin indicados em files. Executar somente na instância Poloni após revisar IDs e mudanças posteriores. O diretório privado poloni-catalogo-* no servidor guarda antes.json, depois.json e old. Nunca versionar esses backups. O lote usa transação, valida as rotas pelo método nativo sem gerar chamados e limpa o cache. Em falha após o commit, comparar os dois JSON com o estado atual antes de restaurar os campos afetados. Preservar categorias referenciadas por novos chamados e restaurar arquivos anteriores de old se necessário. Verificar HERANCA_OK e HTTP 200.

## Prévia no formulário

O campo Atribuído exibe o técnico ativo cadastrado na categoria. Selecione outra categoria para atualizar a prévia. Sem responsável ativo, aparece “A definir”. O campo é somente leitura e o servidor determina a atribuição ao criar o chamado.

## Pesquisa de categorias

Na criação de chamados, pesquise por nome ou caminho sem acentos. Clique no resultado ou use as setas e Enter. Esc limpa o texto. A seleção dispara o evento original do GLPI. O Self-Service usa as opções visíveis e atualiza a prévia. O técnico consulta todas as páginas do seletor da entidade e tipo, preservando as regras de atribuição. O campo original permanece disponível. Valide com node --test tests/categories.cjs tests/self-navigation.cjs.
