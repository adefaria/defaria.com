<!DOCTYPE html>
<html lang="en" data-theme="<?php echo isset($_COOKIE['user_theme_override']) ? htmlspecialchars($_COOKIE['user_theme_override']) : ''; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Andrew DeFaria</title>
    <?php
    $favicon = "/Icons/Home.ico";
    $reltype = "image/x-icon";

    // Check URL to set specific favicons
    $req_url = $_SERVER['REQUEST_URI'];
    if (isset($_GET['url'])) {
        $req_url = $_GET['url'];
    }

    // Simple substring matching for context
    if (stripos($req_url, 'song') !== false || stripos($req_url, 'music') !== false) {
        $favicon = "/songbook/Music.ico";
        $reltype = "image/x-icon";
    } elseif (stripos($req_url, 'maps') !== false) {
        $favicon = "/maps/MAPS.png";
        $reltype = "image/png";
    }
    ?>
    <link rel="icon" href="<?php echo $favicon; ?>?v=<?php echo time(); ?>" type="<?php echo $reltype; ?>">
    <link rel="shortcut icon" href="<?php echo $favicon; ?>?v=<?php echo time(); ?>" type="<?php echo $reltype; ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Outfit:wght@500;700&family=Dancing+Script:wght@700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="/css/style.css?v=<?php echo filemtime(__DIR__ . '/../css/style.css'); ?>">
    <script>
        (function () {
            var mode = null;
            try { mode = localStorage.getItem('defaria_theme'); } catch (e) {}
            if (!mode) {
                try { mode = localStorage.getItem('user_theme_override'); } catch (e) {}
            }
            if (!mode) {
                try {
                    var match = document.cookie.match(/(^| )user_theme_override=([^;]+)/);
                    if (match) mode = match[2];
                } catch (e) {}
            }
            if (!mode) mode = 'system';
            var effective = mode;
            if (mode === 'system') {
                effective = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-theme', effective);
        })();
    </script>
    <script language="JavaScript1.2" src="/JavaScript/UIUtils.js"
        type="text/javascript"></script>
    <script language="JavaScript1.2" src="/maps/JavaScript/CheckAddress.js"
        type="text/javascript"></script>

</head>

<?php include_once __DIR__ . '/../php/site-functions.php'; ?>

<body>
    <!-- Body starts here, app structure follows in index.php -->