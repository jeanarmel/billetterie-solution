<!DOCTYPE html>
<html lang="fr">
<body style="font-family: Arial, sans-serif; color: #1F2933;">
    <h2 style="color: #12355B;">Merci pour votre commande !</h2>
    <p>Bonjour {{ $order->user->name }},</p>
    <p>
        Vos {{ $order->tickets->count() }} billet(s) pour <strong>{{ $order->event->title }}</strong>,
        le {{ $order->event->starts_at->translatedFormat('j F Y \à H\hi') }}, sont en pièces jointes.
    </p>
    <p>Présentez le QR code de chaque billet à l'entrée.</p>
    <p style="color: #5F6B7A; font-size: 12px;">Commande n° {{ $order->id }} — total {{ number_format((float) $order->total, 0, ',', ' ') }} {{ $order->currency }}</p>
</body>
</html>
