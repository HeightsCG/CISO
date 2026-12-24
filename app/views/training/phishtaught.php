<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>You failed a phishing test | <?php echo htmlspecialchars(html_entity_decode((string) $this->firm_name, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="/css/site.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/site.css'); ?>">
<script src="https://kit.fontawesome.com/5ec0dddd80.js" crossorigin="anonymous"></script>
</head>
<body class="taughtpage">
<main class="taught">
    <div class="taught__card">
        <div class="taught__mark"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></div>
        <h1 class="taught__title">You failed a phishing test</h1>
        <p class="taught__lead"><?php echo htmlspecialchars(html_entity_decode((string) $this->firm_name, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?> sent that email as a test, and you clicked the link. No account was affected. A real one could have given a criminal access to your account.</p>
        <?php if (is_array($this->fail_video)) { ?>
        <figure class="taught__video">
            <video controls playsinline preload="metadata" controlsList="nodownload">
                <source src="<?php echo htmlspecialchars((string) $this->fail_video['src'], ENT_QUOTES, 'UTF-8'); ?>" type="video/mp4">
            </video>
            <figcaption class="taught__video-cap"><?php echo htmlspecialchars((string) $this->fail_video['title'], ENT_QUOTES, 'UTF-8'); ?></figcaption>
        </figure>
        <?php } ?>
        <?php if ($this->message !== '') { ?>
        <div class="taught__body"><?php echo htmlspecialchars($this->message, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php } ?>
        <?php if ((string) $this->take_url !== '') { ?>
        <a class="btn btn--primary taught__cta" href="<?php echo htmlspecialchars((string) $this->take_url, ENT_QUOTES, 'UTF-8'); ?>">Start Your Training</a>
        <?php } ?>
    </div>
</main>
</body>
</html>
