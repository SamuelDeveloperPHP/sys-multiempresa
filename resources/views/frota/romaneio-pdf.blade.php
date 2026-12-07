<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17324d}h1{font-size:22px}table{width:100%;border-collapse:collapse;margin:20px 0}th,td{border:1px solid #ccd6e3;padding:8px;text-align:left}.notice{padding:12px;background:#edf3fa}.hash{font-size:9px;word-break:break-all}</style></head><body>
<h1>{{ $record->numero }} · Versão {{ $version->version }}</h1>
<p class="notice">{{ $record->current_version === $version->version && in_array($record->status, ['disponibilizado','recebido','em_execucao','concluido']) ? 'VERSÃO APROVADA — consultar o estado operacional no sistema.' : 'VERSÃO HISTÓRICA / NÃO LIBERADA PARA DESPACHO' }}</p>
<p>Veículo: {{ $version->snapshot['veiculo']['prefixo'] }} · {{ $version->snapshot['veiculo']['placa'] }}</p>
<p>Motorista: {{ $version->snapshot['motorista_nome'] }} · Destinatário da carga: {{ $version->snapshot['destinatario'] }}</p>
@foreach (['origem_endereco'=>'Origem','destino_endereco'=>'Destino'] as $field=>$label)<p><strong>{{ $label }}:</strong> {{ implode(', ', array_filter(\Illuminate\Support\Arr::only($version->snapshot[$field] ?? [], ['logradouro','numero','complemento','bairro','cidade','uf','cep']))) }}</p>@endforeach
<table><thead><tr><th>Descrição</th><th>Quantidade</th><th>Unidade</th><th>Volumes</th><th>Peso (kg)</th></tr></thead><tbody>@foreach ($version->snapshot['itens'] as $item)<tr><td>{{ $item['descricao'] }}</td><td>{{ $item['quantidade'] }}</td><td>{{ $item['unidade'] }}</td><td>{{ $item['volumes'] }}</td><td>{{ $item['peso_kg'] }}</td></tr>@endforeach</tbody></table>
<p>Total: {{ $version->snapshot['volumes_total'] }} volumes · {{ $version->snapshot['peso_total_kg'] }} kg</p>
<p>O recebimento deste documento não comprova conferência física da carga ou entrega ao destinatário.</p>
<p class="hash">Hash SHA-256: {{ $version->hash }}</p><p>Consulte a versão e o recibo no sistema autenticado. Impressão em {{ now()->format('d/m/Y H:i:s') }}.</p>
</body></html>
