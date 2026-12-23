<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title>Connecting</title>
</head>
<body>
<script>
(function () {

    var channel = new BroadcastChannel('training_directory');

    channel.postMessage({
        client_id: <?php echo (int) $this->client_id; ?>,
        ok: <?php echo $this->ok ? 'true' : 'false'; ?>,
        message: <?php echo json_encode((string) $this->message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
    });

    window.close();

    setTimeout(function () {
        window.location.replace('/clients/detail/id/<?php echo (int) $this->client_id; ?>');
    }, 600);
})();
</script>
</body>
</html>
