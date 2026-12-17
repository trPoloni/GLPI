# Poloni Microsoft 365 para GLPI 12

No portal, abra Apps → GLPI. Use Entrar com Microsoft 365 em nova aba. O login local continua disponível. O aplicativo Web usa OAuth com PKCE, Graph /me e tenant único. A credencial fica no volume privado GLPI_CONFIG_DIR/polonientra.key com modo 0600. Renovar antes de 15/06/2027.

Em Configuração → Plugins → Poloni Microsoft 365, abra a configuração ou acesse /plugins/polonientra/front/import. Selecione a entidade antes de importar. Marque até 50 contas e confirme. O vínculo usa o identificador imutável do Entra. Confira os perfis em Administração → Usuários → Autorizações. A criação concede Self-Service sem recursão. Contas preexistentes exigem revisão manual. Não há concessão de perfil no login.

Execute ops/polonientra-directory.sh no host a cada 10 minutos. A consulta ao Graph ocorre no serviço da intranet com a integração já instalada. Apenas membros ativos do domínio corporativo são listados. O catálogo é privado e expira para importação em 30 minutos. A atualização não desativa contas nem encerra sessões existentes. Remova a autorização no GLPI em desligamentos.

Para reverter, desative o plugin pelo GLPI, remova a tarefa de atualização e revogue apenas a credencial e o retorno Web deste plugin no Entra.

## Contas locais vinculadas

O arquivo privado polonientra-links.json em GLPI_CONFIG_DIR associa o identificador de objeto do Entra ao id numérico, login local e email principal do GLPI. Configure apenas após conferir a identidade no tenant. Cada entrada usa os campos id, login e email. Para desfazer o vínculo, remova a entrada correspondente. A senha local e as autorizações permanecem inalteradas. A troca do login ou do e-mail principal exige nova conferência.
