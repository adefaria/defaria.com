<?php
/**
 * account.php
 * Self-service account management page for authenticated users.
 * Allows users to update their own profile, email, and password,
 * and view their assigned restricted page permissions.
 */

require_once __DIR__ . '/php/auth.php';

$currentUser = SiteAuth::getCurrentUser();

if (!$currentUser) {
    header('Location: /login.php?redirect=/account.php');
    exit;
}

$isSetup = !empty($currentUser['must_change_password']);
$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? '';
$redirectPath = $redirect ? (parse_url($redirect, PHP_URL_PATH) ?: '') : '';
$redirectQuery = $redirect ? parse_url($redirect, PHP_URL_QUERY) : '';
$safeRedirect = $redirectPath ? ($redirectPath . ($redirectQuery ? '?' . $redirectQuery : '')) : '';
if (in_array($redirectPath, ['/login.php', '/login', '/logout.php', '/logout', '/account.php', '/account'], true)) {
    $safeRedirect = '';
}

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $username = $currentUser['username'];

    if ($action === 'update_profile') {
        $new_name = trim($_POST['display_name'] ?? '');
        $new_email = trim($_POST['email'] ?? '');

        if (!empty($new_email) && !filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = 'Please enter a valid email address.';
        } else {
            SiteAuth::saveUser(
                $username,
                null,
                $new_name ?: $currentUser['display_name'],
                $new_email,
                null,
                null
            );
            $currentUser = SiteAuth::getCurrentUser();
            $success_msg = 'Your account details have been updated.';
        }
    } elseif ($action === 'change_password') {
        $current_pass = $_POST['current_password'] ?? '';
        $new_pass = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';

        if (!$isSetup && !password_verify($current_pass, $currentUser['password_hash'])) {
            $error_msg = 'Current password is incorrect.';
        } elseif (strlen($new_pass) < 6) {
            $error_msg = 'New password must be at least 6 characters.';
        } elseif ($new_pass !== $confirm_pass) {
            $error_msg = 'New password and confirmation do not match.';
        } else {
            SiteAuth::saveUser(
                $username,
                $new_pass,
                $currentUser['display_name'] ?? ucfirst($username),
                null,
                null,
                false
            );
            $currentUser = SiteAuth::getCurrentUser();
            $isSetup = !empty($currentUser['must_change_password']);
            $success_msg = 'Your password has been updated successfully.';
        }
    }
}

$isAdmin = SiteAuth::isAdmin($currentUser);
$restrictedPages = SiteAuth::getRestrictedPages();
$userAllowedKeys = $currentUser['allowed_pages'] ?? [];

$page_title = "My Account";
include 'includes/frame_header.php';
?>

<style>
    .account-container {
        max-width: 820px;
        margin: 20px auto;
        padding: 0 15px;
    }

    .account-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 25px;
        border-bottom: 2px solid var(--outline-variant);
        padding-bottom: 15px;
        flex-wrap: wrap;
        gap: 10px;
    }

    .account-title {
        color: var(--google-blue);
        margin: 0;
        font-size: 2rem;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .card-box {
        background: var(--surface-color);
        border: 1px solid var(--outline-variant);
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 25px;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
    }

    .alert {
        padding: 12px 18px;
        border-radius: 6px;
        margin-bottom: 20px;
        font-weight: 500;
    }

    .alert-info {
        background: rgba(66, 133, 244, 0.14);
        color: #1967d2;
        border: 1px solid rgba(66, 133, 244, 0.35);
    }

    :root[data-theme="dark"] .alert-info {
        color: #8ab4f8;
    }

    .alert-success {
        background: rgba(52, 168, 83, 0.15);
        color: #2e7d32;
        border: 1px solid rgba(52, 168, 83, 0.3);
    }

    :root[data-theme="dark"] .alert-success {
        color: #81c784;
    }

    .alert-danger {
        background: rgba(234, 67, 53, 0.15);
        color: #c62828;
        border: 1px solid rgba(234, 67, 53, 0.3);
    }

    :root[data-theme="dark"] .alert-danger {
        color: #e57373;
    }

    .form-row {
        display: flex;
        gap: 15px;
        flex-wrap: wrap;
        margin-bottom: 15px;
    }

    .form-group {
        flex: 1;
        min-width: 220px;
        margin-bottom: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 0.9rem;
        font-weight: 500;
        color: var(--on-surface-variant);
    }

    .form-control {
        width: 100%;
        padding: 9px 12px;
        border: 1px solid var(--outline-variant);
        border-radius: 6px;
        background: var(--surface-color);
        color: var(--on-surface);
        box-sizing: border-box;
        font-family: inherit;
        font-size: 0.95rem;
    }

    .form-control:disabled {
        opacity: 0.7;
        cursor: not-allowed;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--google-blue);
        box-shadow: 0 0 0 2px rgba(66, 133, 244, 0.2);
    }

    .btn {
        padding: 9px 18px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        font-size: 0.95rem;
        transition: opacity 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
    }

    .btn:hover {
        opacity: 0.9;
    }

    .btn-primary {
        background: var(--google-blue);
        color: white;
    }

    .btn-secondary {
        background: var(--outline-variant);
        color: var(--on-surface);
    }

    .perm-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: 10px;
        margin-top: 12px;
    }

    .perm-item {
        display: block;
        padding: 10px 12px;
        border: 1px solid var(--outline-variant);
        border-radius: 6px;
        text-decoration: none;
        color: var(--on-surface);
        transition: border-color 0.2s;
    }

    .perm-item:hover {
        border-color: var(--google-blue);
    }

    .perm-item strong {
        display: block;
        color: var(--google-blue);
        margin-bottom: 3px;
    }

    .perm-item span {
        font-size: 0.82rem;
        color: var(--on-surface-variant);
    }
</style>

<main class="container account-container">
    <div class="account-header">
        <h1 class="account-title">
            <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                <circle cx="12" cy="7" r="4"></circle>
            </svg>
            My Account
        </h1>
        <div style="display: flex; gap: 10px; align-items: center;">
            <?php if ($isAdmin): ?>
                <a href="/users.php" class="btn btn-secondary">Admin Users</a>
            <?php endif; ?>
            <a href="/logout.php" class="btn btn-secondary">Log Out</a>
        </div>
    </div>

    <?php if ($isSetup): ?>
        <div class="alert alert-info">
            Welcome, <strong><?php echo htmlspecialchars($currentUser['display_name'] ?? $currentUser['username']); ?></strong>!
            Please set your new password below to complete your account setup.
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="alert alert-success">
            ✓ <?php echo htmlspecialchars($success_msg); ?>
            <?php if ($safeRedirect && !$isSetup): ?>
                <div style="margin-top: 10px;">
                    <a href="<?php echo htmlspecialchars($safeRedirect); ?>" class="btn btn-primary">
                        Continue to <?php echo htmlspecialchars($safeRedirect); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="alert alert-danger">⚠ <?php echo htmlspecialchars($error_msg); ?></div>
    <?php endif; ?>

    <!-- Change / Set Password -->
    <div class="card-box">
        <h2 style="font-size: 1.25rem; margin-top: 0; margin-bottom: 15px; color: var(--on-surface);">
            <?php echo $isSetup ? 'Set Your Password' : 'Change Password'; ?>
        </h2>
        <form method="post" action="/account.php" autocomplete="off">
            <input type="hidden" name="action" value="change_password">
            <?php if ($safeRedirect): ?>
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($safeRedirect); ?>">
            <?php endif; ?>

            <?php if (!$isSetup): ?>
                <div class="form-group">
                    <label for="current_password">Current Password *</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label for="new_password">New Password *</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" required minlength="6" autocomplete="new-password" placeholder="At least 6 characters">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm New Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6" autocomplete="new-password" placeholder="Repeat new password">
                </div>
            </div>

            <div style="text-align: right;">
                <button type="submit" class="btn btn-primary">
                    <?php echo $isSetup ? 'Set Password' : 'Update Password'; ?>
                </button>
            </div>
        </form>
    </div>

    <!-- Profile Details -->
    <div class="card-box">
        <h2 style="font-size: 1.25rem; margin-top: 0; margin-bottom: 15px; color: var(--on-surface);">
            Account Details
        </h2>
        <form method="post" action="/account.php" autocomplete="off">
            <input type="hidden" name="action" value="update_profile">
            <?php if ($safeRedirect): ?>
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($safeRedirect); ?>">
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label for="account_username">Username</label>
                    <input type="text" id="account_username" class="form-control" value="<?php echo htmlspecialchars($currentUser['username']); ?>" disabled>
                </div>
                <div class="form-group">
                    <label for="account_role">Role</label>
                    <input type="text" id="account_role" class="form-control" value="<?php echo $isAdmin ? 'Administrator (Full Access)' : 'User'; ?>" disabled>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="display_name">Display Name</label>
                    <input type="text" id="display_name" name="display_name" class="form-control" value="<?php echo htmlspecialchars($currentUser['display_name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" value="<?php echo htmlspecialchars($currentUser['email'] ?? ''); ?>" placeholder="you@example.com">
                </div>
            </div>

            <div style="text-align: right;">
                <button type="submit" class="btn btn-primary">Save Details</button>
            </div>
        </form>
    </div>

    <!-- Assigned Restricted Pages (Read-Only) -->
    <div class="card-box">
        <h2 style="font-size: 1.25rem; margin-top: 0; margin-bottom: 6px; color: var(--on-surface);">
            Restricted Page Access
        </h2>
        <p style="margin-top: 0; font-size: 0.9rem; color: var(--on-surface-variant);">
            <?php if ($isAdmin): ?>
                As the administrator, you have access to all restricted pages.
            <?php else: ?>
                These are the restricted pages your account is authorized to access. Only the administrator can modify these permissions.
            <?php endif; ?>
        </p>

        <?php if ($isAdmin): ?>
            <div class="perm-grid">
                <?php foreach ($restrictedPages as $page): ?>
                    <a href="<?php echo htmlspecialchars($page['url']); ?>" target="_top" class="perm-item">
                        <strong><?php echo htmlspecialchars($page['label']); ?></strong>
                        <span><?php echo htmlspecialchars($page['description']); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php elseif (empty($userAllowedKeys)): ?>
            <p style="color: var(--on-surface-variant); font-style: italic; margin-bottom: 0;">
                Your account currently has no restricted pages assigned.
            </p>
        <?php else: ?>
            <div class="perm-grid">
                <?php foreach ($userAllowedKeys as $key): ?>
                    <?php if (isset($restrictedPages[$key])): $page = $restrictedPages[$key]; ?>
                        <a href="<?php echo htmlspecialchars($page['url']); ?>" target="_top" class="perm-item">
                            <strong><?php echo htmlspecialchars($page['label']); ?></strong>
                            <span><?php echo htmlspecialchars($page['description']); ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php include 'includes/footer.php'; ?>
