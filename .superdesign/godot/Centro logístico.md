# Centro logístico

Cena isométrica para a landing page de gestão de frotas, desenvolvida no Godot 4.7.2 com exportação Web em uma única thread.

## Direção visual

Fundo branco, grade isométrica discreta, galpão verde com cobertura amarela, oficina, expedição, estantes, contêiner e empilhadeiras. Legendas e controles em português brasileiro.

## Operação

Quatro posições de atendimento compartilham uma faixa de circulação de sentido único. A troca ocorre em sequência. Cada veículo sai de frente, segue para a esquerda e libera o trajeto para o próximo veículo, que alinha e estaciona de ré.

Os modelos são representações procedurais inspiradas em Renault Master, Ducato, Ford 608 clássico, caminhões Mercedes e Volvo e ônibus. A geometria atual é ilustrativa. A correspondência exata com modelos 2025 depende da substituição por modelos 3D específicos.

## Arquivos

- Abra `project.godot` no Godot para editar a cena.
- `logistics.gd` contém o cenário e os trajetos.
- `vehicles.gd` contém a construção dos veículos.
- `export_presets.cfg` define a exportação Web.
- A exportação fica em `public/godot/patio/`, a partir da raiz do repositório.
- `modelo-isometrico.html`, na pasta superior, integra a animação à página.

## Prévia local

Na raiz do repositório, execute `python .superdesign/godot/preview.py` e abra `http://127.0.0.1:8016/`.

## Verificação

Execute o Godot com `--headless --path .superdesign/godot -- --verify` para conferir os trajetos e as fases da animação.

Esta nota pode ser aberta ou copiada para um cofre do Obsidian.
