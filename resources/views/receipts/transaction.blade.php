<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 24px 28px; }
        body { color: #17202a; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { font-size: 22px; margin: 0; }
        h2 { font-size: 13px; margin: 22px 0 8px; }
        p { margin: 5px 0; }
        .muted { color: #5b6573; }
        .header { border-bottom: 2px solid #17202a; padding-bottom: 14px; }
        .row { width: 100%; }
        .row td { vertical-align: top; width: 50%; }
        table.items { border-collapse: collapse; width: 100%; }
        .items th, .items td { border-bottom: 1px solid #d7dce2; padding: 8px 6px; text-align: left; vertical-align: top; }
        .items th { background: #f0f3f6; }
        .amount { text-align: right !important; white-space: nowrap; }
        .totals { margin-left: auto; margin-top: 18px; width: 48%; }
        .totals td { padding: 5px; }
        .grand-total { border-top: 2px solid #17202a; font-size: 14px; font-weight: bold; }
        .footer { border-top: 1px solid #d7dce2; color: #5b6573; margin-top: 28px; padding-top: 10px; }
    </style>
</head>
<body>
@php
    $transaction = $snapshot['transaction'];
    $shop = $snapshot['shop'];
    $counterparty = $snapshot['counterparty'];
    $currency = $shop['currency'] ?? 'XOF';
    $money = static fn ($amount): string => number_format((int) $amount, 0, ',', ' ').' '.$currency;
    $typeLabels = [
        'purchase' => 'Bon d’achat',
        'retail_sale' => 'Reçu de vente au détail',
        'wholesale_sale' => 'Facture de vente en gros',
        'exchange' => 'Reçu d’échange',
    ];
    $directionLabels = ['in' => 'Reçu par la boutique', 'out' => 'Remis au client'];
    $paymentMethodLabels = [
        'cash' => 'Espèces',
        'wave' => 'Wave',
        'orange_money' => 'Orange Money',
        'bank_transfer' => 'Virement',
        'other' => 'Autre',
    ];
    $occurredAt = \Illuminate\Support\Carbon::parse($transaction['occurred_at'])
        ->setTimezone($shop['timezone'] ?? 'Africa/Dakar')
        ->format('d/m/Y H:i');
@endphp
<div class="header">
    <table class="row"><tr>
        <td>
            @if (! empty($shop['logo_path']))
                @php $logoFile = \Illuminate\Support\Facades\Storage::disk('local')->path($shop['logo_path']); @endphp
                @if (extension_loaded('gd') && is_file($logoFile))<img src="{{ $logoFile }}" alt="Logo {{ $shop['name'] }}" style="max-height: 56px; max-width: 160px; margin-bottom: 8px;">@endif
            @endif
            <h1>{{ $shop['name'] }}</h1>
            @if (! empty($shop['address']))<p>{{ $shop['address'] }}</p>@endif
            @if (! empty($shop['ninea']))<p>NINEA : {{ $shop['ninea'] }}</p>@endif
            @if (! empty($shop['rccm']))<p>RCCM : {{ $shop['rccm'] }}</p>@endif
            @if ($shop['receipt_show_contact'] ?? true)
                @if (! empty($shop['contact_phone']))<p>{{ $shop['contact_phone'] }}</p>@endif
                @if (! empty($shop['whatsapp']))<p>WhatsApp : {{ $shop['whatsapp'] }}</p>@endif
                @if (! empty($shop['email']))<p>{{ $shop['email'] }}</p>@endif
            @endif
        </td>
        <td class="amount">
            <strong>{{ $typeLabels[$transaction['type']] ?? 'Reçu de transaction' }}</strong>
            <p>Référence : {{ $snapshot['receipt_number'] }}</p>
            <p class="muted">{{ $occurredAt }}</p>
        </td>
    </tr></table>
</div>

<h2>Partie concernée</h2>
<p><strong>{{ ucfirst($counterparty['type'] ?? 'tiers') }} :</strong> {{ $counterparty['name'] ?? 'Non renseigné' }}</p>
<p class="muted">Transaction : {{ $transaction['id'] }}</p>

<h2>Détail</h2>
<table class="items">
    <thead><tr>
        <th>Appareil</th>
        <th>Mouvement</th>
        <th>IMEI</th>
        <th class="amount">Prix</th>
        <th class="amount">Remise</th>
        <th class="amount">Net</th>
    </tr></thead>
    <tbody>
    @foreach ($snapshot['items'] as $item)
        <tr>
            <td>{{ $item['description'] }}</td>
            <td>{{ $directionLabels[$item['direction']] ?? $item['direction'] }}</td>
            <td>{{ empty($item['imeis']) ? '—' : implode(', ', $item['imeis']) }}</td>
            <td class="amount">{{ $money($item['unit_amount']) }}</td>
            <td class="amount">{{ $money($item['discount_amount']) }}</td>
            <td class="amount">{{ $money($item['line_amount']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    @if ($transaction['type'] === 'exchange')
        <tr><td>Valeur des appareils repris</td><td class="amount">{{ $money($transaction['incoming_amount']) }}</td></tr>
        <tr><td>Valeur des appareils remis</td><td class="amount">{{ $money($transaction['outgoing_amount']) }}</td></tr>
        <tr class="grand-total"><td>Complément à régler</td><td class="amount">{{ $money($transaction['total_amount']) }}</td></tr>
        <tr><td colspan="2" class="amount">{{ match ($transaction['balance_direction']) { 'customer_owes' => 'Dû par le client', 'shop_owes' => 'Dû par la boutique', default => 'Aucun complément' } }}</td></tr>
    @else
        <tr><td>Sous-total</td><td class="amount">{{ $money($transaction['subtotal_amount']) }}</td></tr>
        <tr><td>Remise</td><td class="amount">{{ $money($transaction['discount_amount']) }}</td></tr>
        <tr class="grand-total"><td>Total</td><td class="amount">{{ $money($transaction['total_amount']) }}</td></tr>
    @endif
</table>

<div class="footer">
    <p>Document généré le {{ \Illuminate\Support\Carbon::parse($snapshot['issued_at'])->setTimezone($shop['timezone'] ?? 'Africa/Dakar')->format('d/m/Y H:i') }}.</p>
    <p>Document de transaction; les règlements enregistrés sont consultables séparément.</p>
    @if (($shop['default_warranty_months'] ?? 0) > 0)<p>Garantie par défaut : {{ $shop['default_warranty_months'] }} mois.</p>@endif
    @if (! empty($shop['receipt_footer']))<p>{{ $shop['receipt_footer'] }}</p>@endif
    @if (! empty($shop['payment_methods']))<p>Moyens de paiement acceptés : {{ collect($shop['payment_methods'])->map(fn ($method) => $paymentMethodLabels[$method] ?? $method)->join(', ') }}.</p>@endif
    <p>Les montants sont indiqués en {{ $currency }}.</p>
</div>
</body>
</html>
