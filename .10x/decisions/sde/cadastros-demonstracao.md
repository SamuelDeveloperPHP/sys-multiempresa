# Cadastros para demonstração

Solicitação de 27/11/2026: substituir os cadastros por Funcionário 1–21 e Filial 1–3, sete funcionários por filial. Após esclarecer os vínculos obrigatórios, o usuário autorizou zerar todo o estoque e os veículos também. Preservam-se empresas, usuários de acesso, autenticação e permissões.

## Implementação

- `CompanyController`: índice passa a exibir a empresa atual; edição/criação/exclusão exigem `super_admin`, além da permissão de módulo existente. Show/edit/update/logo validam empresa atual e vínculo do usuário.
- Logo PNG/JPG/WebP até 2 MB, máximo 4096 px; armazenamento privado e entrega autenticada. Reposição preserva a imagem antiga até concluir a gravação.
- Lista, criação, edição, perfil, documentos e demais abas de funcionários usam `FleetEmployeeLayout`, paleta clara, Archivo e descrições legíveis; rótulos Filial e filtro por filial.
- `demo:reiniciar-operacao --company=1`: simulação. `--execute`: backup integral privado, limpeza operacional em transação, mock com IDs explícitos e ajuste posterior de AUTO_INCREMENT no MySQL. Restrito a local/teste e ao banco MySQL local `sys_engeativos`.
- Backup JSONL gzip em `storage/app/private/demo-backups`, com DDL por tabela MySQL, dados por registro (array serializado em base64, preservando campos binários), contagem por tabela e conferência completa antes da limpeza. Os backups contêm dados privados e não devem ser publicados.
- Comando anterior `demo:reiniciar-funcionarios` permite reset restrito a funcionários; a execução autorizada nesta tarefa usa o comando completo.
- Filiais usam nomes e endereços fictícios; CPFs/CNPJs deliberadamente inválidos e e-mails `example.invalid`. Nenhum usuário de acesso novo é criado.

## Verificação

Testes de autorização por empresa e tipo de usuário, upload/substituição de logo, rejeição de SVG, backup, simulação, reset, IDs e distribuição 7/7/7. Validação real via navegador e banco local após execução.

## Recuperação

O backup inclui todas as tabelas, inclusive as preservadas. Uma restauração deve ocorrer com o aplicativo parado, no mesmo schema, limpando e reinserindo os registros na ordem de dependências ou sob constraints suspensas apenas na conexão de restauração. Ler `data` com `base64_decode` e `unserialize(..., ['allowed_classes' => false])`, conferir as contagens do trailer e as FKs antes de liberar o aplicativo. Não restaurar automaticamente sobre trabalho novo.

## Resultado confirmado no banco local

Filiais 1–3, funcionários 1–21 distribuídos 7/7/7. Produtos, movimentações, saldos, veículos, pneus, fornecedores, documentos e anexos vazios. Preservados 5 usuários, 3 empresas e 230 permissões. AUTO_INCREMENT confirmado com information_schema_stats_expiry=0: filiais 4, funcionários 22, anexos/documentos/produtos/veículos 1.

Backups originais em `storage/app/private/demo-backups/operacao-20261127-224810-024d603f.jsonl.gz` (estado inicial integral) e `operacao-20261127-225828-293bc2e5.jsonl.gz` (segunda execução). Não publicar.

Build aprovado. Suíte de 16 testes/145 asserções aprovada antes do ajuste final de compatibilidade; teste final de reset com schema legado: 1 teste/16 asserções; filtro por filial: 1 teste/14 asserções. A ficha da empresa foi conferida visualmente; após reiniciar o servidor, a sessão passou a exigir novo 2FA, impedindo a revisão visual final dos funcionários autenticados.

## Revisão visual autenticada — 28/11/2026

Após o usuário confirmar o 2FA, revisadas lista, filtro da Filial 1 (sete registros), perfil, documentos obrigatórios/gerais, criação/edição de funcionário, ficha única da empresa e campo de logo. Nenhum erro de JavaScript observado nessas páginas. Corrigida a formatação de nascimento/admissão que convertia meia-noite UTC e mostrava o dia anterior: perfil confirmado com 01/01/1990 e 05/01/2026. Novo build aprovado. Nenhum reset adicional executado.
