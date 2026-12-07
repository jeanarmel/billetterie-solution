<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1F2933; margin: 0; }
        .band { background: #12355B; color: #fff; padding: 18px 24px; border-bottom: 4px solid #E95420; }
        .band h1 { margin: 0; font-size: 20px; }
        .band p { margin: 4px 0 0; font-size: 11px; color: #E6EDF5; }
        .body { padding: 20px 24px; }
        td { vertical-align: top; font-size: 12px; padding: 3px 0; }
        .label { color: #5F6B7A; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; }
        .code { font-family: DejaVu Sans Mono, monospace; font-size: 9px; color: #5F6B7A; }
    </style>
</head>
<body>
<div class="band">
    <h1>{{ $order->event->title }}</h1>
    <p>{{ $order->event->starts_at->translatedFormat('l j F Y \à H\hi') }} · {{ $order->event->venue->name }}, {{ $order->event->venue->city }}</p>
</div>
<div class="body">
    <table width="100%">
        <tr>
            <td>
                <div class="label">Porteur</div>
                <div>{{ $ticket->holder_name }}</div>
                <br>
                <div class="label">Catégorie</div>
                <div>{{ $ticket->ticketCategory->name }} — {{ number_format((float) $ticket->ticketCategory->price, 0, ',', ' ') }} {{ $ticket->ticketCategory->currency }}</div>
                <br>
                <div class="label">Commande</div>
                <div>n° {{ $order->id }}</div>
            </td>
            <td width="170" align="right">
                <img src="{{ $qr }}" width="160" height="160" alt="QR code">
                <div class="code">{{ $ticket->code }}</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
