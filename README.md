# sys-multiempresa

Sistema de gestão operacional multiempresa em Laravel 12, Inertia e React: frota, estoque, funcionários e fornecedores separados por empresa e filial.

## Destaques

- **Contexto de empresa e filial:** consultas, vínculos de URL e gravações ficam restritos à filial ativa ([detalhes](docs/contexto-operacional.md))
- **Frota:** movimentações, romaneios e controle de pneus com indicadores ([indicadores](docs/pneus-indicadores.md))
- **Defeitos em modelo 3D** do veículo, com fotos, gravidade e prazo ([detalhes](docs/defeitos-3d.md))
- **PWA mobile** com fila offline
- **Segurança:** permissões por módulo, 2FA e WebAuthn

## Stack

PHP 8.2 · Laravel 12 · Inertia · React 19 · Vite · Tailwind · Three.js · MySQL / SQLite

## Rodando localmente

Requisitos: PHP 8.2 ou superior (com as extensões `bcmath`, `curl`, `dom`, `exif`, `fileinfo`, `gd`, `mbstring`, `pdo_mysql`, `pdo_sqlite`, `soap`, `xml` e `zip`), Composer, Node.js 24 e MySQL 8.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
# configure DB_CONNECTION=mysql e as demais variáveis DB_* no .env
php artisan migrate --seed
npm run build
php artisan serve
```

## Testes e CI

```bash
vendor/bin/phpunit
node --test tests/Frontend/*.test.mjs
```

Fora do Windows, defina `VIEW_COMPILED_PATH` para `storage/framework/views` (caminho absoluto) antes de rodar o PHPUnit.

A cada push na `main` e em cada pull request, o CI roda os testes de front, o build e o PHPUnit em SQLite e MySQL 8.4.
