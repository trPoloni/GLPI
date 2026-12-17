# Poloni Microsoft 365 para GLPI 12

Abra Apps → GLPI no Portal Poloni. A sessão Microsoft do portal identifica o usuário. Ctrl+Alt+G no aplicativo abre o formulário local. O atalho exige a mesma autorização de acesso ao GLPI no portal. Reabra o aplicativo para voltar ao login Microsoft.

A intranet valida a sessão e a permissão do aplicativo antes de enviar o identificador de objeto do Microsoft Entra ao GLPI. A assinatura HMAC usa a chave exclusiva polonientra-portal.key no volume privado GLPI_CONFIG_DIR, modo 0600. Ao trocar SESSION_SECRET na intranet, reprovisione essa chave derivada com HMAC-SHA256 da mensagem poloni-glpi-sso-v1 em hexadecimal. O aplicativo GLPI não depende mais do segredo OAuth anterior.

Em Administração → Usuários, clique em Sincronizar Microsoft 365. Em Configuração → Plugins → Poloni Microsoft 365, abra a configuração ou acesse /plugins/polonientra/front/import dentro do aplicativo. Selecione a entidade antes de importar. Use Sincronizar todos do Microsoft 365 para criar as contas novas em lotes de 20. Mantenha a tela aberta até o término. Para escolher pessoas, marque até 50 e clique em Importar selecionados. O vínculo usa o identificador imutável do Entra. Confira os perfis em Administração → Usuários → Autorizações. A criação concede Self-Service sem recursão. Contas preexistentes exigem revisão manual. Não há concessão de perfil no login.

Execute ops/polonientra-directory.sh no host a cada 10 minutos. A consulta ao Graph ocorre no serviço da intranet. Apenas membros ativos do domínio corporativo são listados. O catálogo privado expira em 30 minutos. A atualização preserva contas e autorizações existentes. Remova a autorização no GLPI em desligamentos.

## Contas locais vinculadas


O arquivo privado polonientra-links.json em GLPI_CONFIG_DIR associa o identificador de objeto do Entra ao id numérico, login local e email principal do GLPI. Configure apenas após conferir a identidade no tenant. Cada entrada usa os campos id, login e email. Para desfazer o vínculo, remova a entrada correspondente. A senha local e as autorizações permanecem inalteradas. A troca do login ou do e-mail principal exige nova conferência.
