<!DOCTYPE html>
<html lang="fr">
<body style="font-family: Arial, sans-serif; color: #1F2933;">
    <h2 style="color: #12355B;">Événement annulé</h2>
    <p>Bonjour {{ $order->user->name }},</p>
    <p>
        L'événement <strong>{{ $order->event->title }}</strong> est annulé par son organisateur.
        Votre commande n° {{ $order->id }} est intégralement remboursée :
        <strong>{{ number_format((float) $order->total, 0, ',', ' ') }} {{ $order->currency }}</strong>.
    </p>
    <p>Vos billets ne sont plus valables.</p>
</body>
</html>
