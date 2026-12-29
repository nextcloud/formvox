<?php
/**
 * FormVox - Password protected form template
 * Shows a password form before accessing the protected form
 */

declare(strict_types=1);

$appId = $_['appId'];
$token = $_['token'];
$error = $_['error'] ?? null;
$title = $_['title'] ?? $l->t('Protected form');
$declarations = '';
foreach ($_['brandingTokens'] ?? [] as $name => $value) {
	$declarations .= $name . ': ' . $value . '; ';
}
?>

<style>
/* Override Nextcloud's public template scroll restrictions */
html, body, #body-public, #content, #content-wrapper, .content {
    height: auto !important;
    min-height: 100vh !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    position: static !important;
}
#body-public {
    background: var(--formvox-page-bg);
}
.password-container {
    /* Nextcloud's own rules for fields and buttons read these; inside the card they take the form's colours. */
    --color-main-background: var(--formvox-bg-primary);
    --color-main-text: var(--formvox-text-primary);
    --color-text-maxcontrast: var(--formvox-text-secondary);
    --color-border-maxcontrast: var(--formvox-border-strong);
    --color-primary-element: var(--formvox-accent);
    --color-primary-element-hover: var(--formvox-accent-hover);
    --color-primary-element-text: var(--formvox-accent-text);
    box-sizing: border-box;
    width: calc(100% - 32px);
    max-width: 400px;
    margin: 100px auto;
    /* Nextcloud's content area is a flex row, which stretched the card to the window's height. */
    align-self: flex-start;
    padding: 40px;
    background: var(--formvox-bg-primary);
    color: var(--formvox-text-primary);
    color-scheme: var(--formvox-color-scheme);
    border-radius: 16px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    text-align: center;
}
.password-container h2 {
    margin: 0 0 8px;
    font-size: 24px;
    font-weight: 600;
    color: var(--formvox-text-primary);
}
.password-container .subtitle {
    color: var(--formvox-text-secondary);
    margin: 0 0 24px;
    font-size: 14px;
}
.password-container .icon-lock {
    width: 64px;
    height: 64px;
    margin: 0 auto 24px;
    background: var(--formvox-bg-secondary);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}
.password-container .icon-lock svg {
    width: 32px;
    height: 32px;
    color: var(--formvox-text-secondary);
}
.password-container form {
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.password-container input[type="password"] {
    width: 100%;
    height: auto;
    margin: 0;
    padding: 12px 16px;
    border: 2px solid var(--formvox-border-strong);
    border-radius: 8px;
    background: var(--formvox-bg-primary);
    color: var(--formvox-text-primary);
    font-size: 16px;
    box-sizing: border-box;
}
.password-container input[type="password"]::placeholder {
    color: var(--formvox-text-secondary);
    opacity: 1;
}
/* In the card's text colour: the accent is the owner's and may not stand out from the card. */
.password-container input[type="password"]:focus,
.password-container button:focus-visible {
    outline: 2px solid var(--formvox-text-primary);
    outline-offset: 2px;
    box-shadow: none;
}
.password-container button,
.password-container button:focus {
    width: 100%;
    min-height: 44px;
    height: auto;
    margin: 0;
    padding: 12px 16px;
    background: var(--formvox-accent);
    color: var(--formvox-accent-text);
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s;
}
.password-container button:hover {
    background: var(--formvox-accent-hover);
}
.password-container .error {
    color: var(--formvox-text-primary);
    background: var(--formvox-bg-primary);
    border: 2px solid var(--formvox-required);
    padding: 12px;
    border-radius: 8px;
    font-size: 14px;
    margin-bottom: 16px;
}
@media (max-width: 480px) {
    .password-container {
        margin: 32px auto;
        padding: 24px;
    }
}
</style>
<?php if ($declarations !== ''): ?>
<style>
/* The form's branding, unless the visitor reads with a high-contrast theme: chosen in Nextcloud, or the system's while no light or dark theme is chosen. */
@media not all and (prefers-contrast: more) {
    body:not([data-themes*="highcontrast"]) { <?php p($declarations); ?>}
}
body:is([data-themes*="light"], [data-themes*="dark"]):not([data-themes*="highcontrast"]) { <?php p($declarations); ?>}
</style>
<?php endif; ?>

<div class="password-container">
    <div class="icon-lock">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
        </svg>
    </div>

    <h2><?php p($title); ?></h2>
    <p class="subtitle"><?php p($l->t('This form is password protected')); ?></p>

    <?php if ($error): ?>
        <div class="error" role="alert"><?php p($error); ?></div>
    <?php endif; ?>

    <form method="post" action="">
        <input
            type="password"
            name="password"
            <?php // TRANSLATORS: Placeholder of the password field of a protected form?>
            placeholder="<?php p($l->t('Enter password')); ?>"
            required
            autofocus
        >
        <button type="submit"><?php p($l->t('Submit')); ?></button>
    </form>
</div>
