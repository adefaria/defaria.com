<?php $page_title = "Projects";
include 'includes/frame_header.php'; ?>
<?php
$project_links = [
    ['title' => 'Speak', 'url' => '/speak', 'target' => '_top', 'desc' => 'Hands-free notification & clipboard text-to-speech Android assistant in Lite and Pro editions.'],
    ['title' => 'CallBouncer', 'url' => '/callbouncer', 'target' => '_top', 'desc' => '100% offline Android call firewall with wildcard, RegEx, and international country code blocking.'],
    ['title' => 'Upload', 'url' => '/upload', 'target' => '_top', 'desc' => 'File upload utility.', 'requires_login' => true],
    ['title' => 'YouTube Download', 'url' => '/ytdownload', 'target' => '_top', 'desc' => 'Download videos from YouTube.', 'requires_login' => true],
    ['title' => "Andrew's Stem Splitter", 'url' => '/uvr', 'target' => '_top', 'desc' => 'AI stem separation tool powered by Ultimate Vocal Remover (UVR5).', 'requires_login' => true]
];
?>

<main class="container">
    <h1 class="page-title">Projects</h1>
    <p class="page-description">Contained here are various projects or utilities that I've been working on.</p>
    <!-- <p>Code, Utilities, and Tools.</p> -->

    <div class="link-grid">

        <?php foreach ($project_links as $link): ?>
            <?php
            // Use target from link data or default to _blank for external
            $target = $link['target'] ?? '_blank';
            $is_external = ($target === '_blank');
            ?>
            <a href="<?php echo $link['url']; ?>"
                class="link-card card-<?php echo strtolower(str_replace(' ', '-', $link['title'])); ?>"
                target="<?php echo $target; ?>">
                <h3>
                    <?php echo $link['title']; ?>
                    <?php if ($is_external): ?>
                        <svg class="external-icon"
                            style="width: 0.8em; height: 0.8em; vertical-align: middle; fill: currentColor; margin-left: 0.3em;"
                            viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M14 3v2h3.59l-9.83 9.83 1.41 1.41L19 6.41V10h2V3h-7zm-2 16H5V5h7V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-7h-2v7z" />
                        </svg>
                    <?php endif; ?>
                    <?php if (!empty($link['requires_login'])): ?>
                        <svg class="lock-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="Requires Login" title="Requires Login">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                    <?php endif; ?>
                </h3>
                <p><?php echo $link['desc']; ?></p>
            </a>
        <?php endforeach; ?>
    </div>
</main>

<style>
    /* Specific styling for Project cards */
    .link-card h3 {
        color: var(--google-green);
    }

    .page-title {
        color: var(--google-green);
    }

    .link-card {
        border-top: 3px solid var(--google-green);
    }
</style>

<?php include 'includes/footer.php'; ?>