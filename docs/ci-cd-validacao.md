# Validação local de CI e preparação de CD

Executada em 07/12/2026 na consolidação das entregas de frotas.

| Verificação | Resultado |
| --- | --- |
| PHPUnit completo, SQLite isolado | 190 testes / 1.781 asserções aprovados |
| Contexto operacional e romaneios, MySQL 8.4.7 descartável | 24 testes / 300 asserções aprovados |
| Testes frontend Node | 10 aprovados |
| Build Vite/PWA | Aprovado |
| Composer validate | Válido, com aviso de versão fixa de predis/predis |
| Composer check-platform-reqs | Aprovado no PHP local |
| Laravel route:list --json | Aprovado |
| git diff --cached --check | Aprovado |
| Seleção de arquivos do pacote CD | Aprovada com -ValidateOnly |

## Escopo

A tabela acima registra as verificações locais de 07/12/2026, sem publicação em produção.

Desde 23/12/2026, o workflow `.github/workflows/ci.yml` roda em cada PR e em cada push na `main`: testes e build do frontend, suíte PHP completa no sqlite e homologação no MySQL 8.4. Ele não publica nada em produção.

`composer validate --strict` retorna aviso por `predis/predis: 2.2`. A restrição existente foi preservada; a validação padrão é aprovada. O build mantém avisos de chunks grandes e base Browserslist antiga. Não são falhas do build.

## Empacotamento

O script `scripts/deploy-build.ps1` agora seleciona somente diretórios e arquivos de aplicação. Exclui dados privados de storage, public/storage, bootstrap/cache, credenciais e ferramentas/protótipos locais. O ZIP normal cria diretórios vazios de runtime em vez de copiar sessões, uploads, backups ou caches locais.

O modo `-ValidateOnly` verifica presença de arquivos essenciais e ausência de caminhos privados na seleção, sem instalar dependências, limpar caches ou gerar ZIP. Não valida um deploy real, configuração de servidor, credenciais, permissões de filesystem ou execução de migrations em produção. As dependências locais de desenvolvimento permanecem instaladas para testes; a release final deve ser gerada com dependências de produção em checkout isolado.

```powershell
./scripts/deploy-build.ps1 -ValidateOnly
```

A exportação Godot em `public/godot/patio` é consumida pela landing e integra o pacote. Fontes e protótipos em `.superdesign` ficam versionados separadamente e não entram na entrega. Caches do Godot e capturas permanecem ignorados.
