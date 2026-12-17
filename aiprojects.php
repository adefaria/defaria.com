<?php $page_title = "AI Projects";
include 'includes/frame_header.php'; ?>
<style>
    /* Specific styling for AI Projects cards */
    .link-card h3 {
        color: var(--google-green);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .card-icon {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        flex-shrink: 0;
        transition: transform 0.2s ease;
    }

    .card-icon-dark {
        display: inline-block;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.4);
    }

    .card-icon-light {
        display: none;
    }

    [data-theme="light"] .card-icon-dark {
        display: none !important;
    }

    [data-theme="light"] .card-icon-light {
        display: inline-block !important;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
    }

    .link-card:hover .card-icon {
        transform: scale(1.12);
    }

    .page-title {
        color: var(--google-green);
    }

    .link-card {
        border-top: 3px solid var(--google-green);
    }
</style>

<?php
$ai_project_links = [
    [
        'title' => 'AI Trader',
        'url' => '/?url=/aitrader',
        'desc' => 'Autonomous portfolio management driven by AI catalyst analysis and systematic risk guardrails.',
        'target' => '_top',
        'requires_login' => true,
        'icon_dark' => '/Icons/aitrader-dark.svg?v=20261116c',
        'icon_light' => '/Icons/aitrader-light.svg?v=20261116c'
    ],
    [
        'title' => "Andrew's Stem Splitter",
        'url' => '/uvr',
        'target' => '_top',
        'desc' => 'AI stem separation tool powered by Ultimate Vocal Remover (UVR5).',
        'requires_login' => true
    ],
    [
        'title' => 'CallBouncer',
        'url' => '/callbouncer',
        'target' => '_top',
        'desc' => '100% offline Android call firewall with wildcard, RegEx, and international country code blocking.'
    ],
    [
        'title' => 'Daily Briefing',
        'url' => '/?url=/briefing',
        'target' => '_top',
        'desc' => 'Morning executive summary of unread emails, calendar schedule, tasks, JobHunt/ReachOut activity, and AI Trader status.',
        'requires_login' => true
    ],
    [
        'title' => 'FDB',
        'url' => '/?url=/fdb',
        'desc' => 'Automated data broker privacy enforcement, legal deletion letters, MAPS reply interception, and re-appearance watchdog.',
        'target' => '_top',
        'requires_login' => true,
        'icon_dark' => '/Icons/fdb-dark.svg',
        'icon_light' => '/Icons/fdb-light.svg'
    ],
    [
        'title' => 'Job Hunt',
        'url' => '/?url=/jobhunt',
        'desc' => 'Track and manage job opportunities, applications, and interview pipelines.',
        'target' => '_top',
        'requires_login' => true,
        'icon_dark' => '/Icons/jobhunt-dark.svg?v=20261116c',
        'icon_light' => '/Icons/jobhunt-light.svg?v=20261116c'
    ],
    [
        'title' => 'MAPS Mobile',
        'url' => '/mapsmobile',
        'desc' => 'Mobile interface for the Mail Authorization and Permission System.',
        'target' => '_top'
    ],
    [
        'title' => 'Reach Out',
        'url' => '/?url=/reachout',
        'desc' => 'Professional networking, recruiter communications, and relationship management.',
        'target' => '_top',
        'requires_login' => true,
        'icon_dark' => '/Icons/reachout-dark.svg?v=20261116c',
        'icon_light' => '/Icons/reachout-light.svg?v=20261116c'
    ],
    [
        'title' => 'Speak',
        'url' => '/speak',
        'target' => '_top',
        'desc' => 'Hands-free notification & clipboard text-to-speech Android assistant in Lite and Pro editions.'
    ],
    [
        'title' => 'Upload',
        'url' => '/upload',
        'target' => '_top',
        'desc' => 'File upload utility.',
        'requires_login' => true
    ],
    [
        'title' => 'Web Monitor',
        'url' => '/webmonitor',
        'target' => '_top',
        'desc' => 'A little PHP app to see if people are viewing pictures and videos of the links I send them.',
        'requires_login' => true
    ],
    [
        'title' => 'YouTube Download',
        'url' => '/ytdownload',
        'target' => '_top',
        'desc' => 'Download videos from YouTube.',
        'requires_login' => true
    ]
];
?>

<main class="container">
    <h1 class="page-title">AI Projects</h1>
    <p class="page-description">Contained here are my AI-powered projects, applications, and utilities.</p>

    <div class="link-grid">
        <?php foreach ($ai_project_links as $link): ?>
            <?php
            $target = $link['target'] ?? '_blank';
            $is_external = ($target === '_blank');
            ?>
            <a href="<?php echo $link['url']; ?>"
                class="link-card card-<?php echo strtolower(str_replace(' ', '-', $link['title'])); ?>"
                target="<?php echo $target; ?>">
                <h3>
                    <?php if (!empty($link['icon_dark'])): ?>
                        <img src="<?php echo $link['icon_dark']; ?>" alt="<?php echo htmlspecialchars($link['title']); ?> (Dark)" class="card-icon card-icon-dark">
                        <img src="<?php echo $link['icon_light']; ?>" alt="<?php echo htmlspecialchars($link['title']); ?> (Light)" class="card-icon card-icon-light">
                    <?php endif; ?>
                    <span><?php echo $link['title']; ?></span>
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

<?php include 'includes/footer.php'; ?>
