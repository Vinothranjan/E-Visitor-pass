<?php
declare(strict_types=1);

namespace Cvms\Core;

/**
 * Shared HTML5 shell helpers adhering to Phase 2 Design System (zero inline JS).
 */
final class Layout
{
    public static function renderHead(string $title, string $assetBase): void
    {
        $escTitle = Security::escape($title);
        $escBase = Security::escape(rtrim($assetBase, '/'));
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$escTitle} — Court Visitor Management System</title>
  <link rel="stylesheet" href="{$escBase}/css/tokens.css">
  <link rel="stylesheet" href="{$escBase}/css/components.css">
  <link rel="stylesheet" href="{$escBase}/css/portals.css">
</head>
<body>
HTML;
    }

    public static function renderPublicHeader(string $homeUrl, string $subtitle, array $navButtons = []): void
    {
        $escHome = Security::escape($homeUrl);
        $escSub = Security::escape($subtitle);
        $navHtml = '';
        foreach ($navButtons as $btn) {
            $cls = Security::escape($btn['class'] ?? 'cvms-btn cvms-btn--secondary cvms-btn--sm');
            $href = Security::escape($btn['href'] ?? '#');
            $label = Security::escape($btn['label'] ?? '');
            $navHtml .= "<a href=\"{$href}\" class=\"{$cls}\">{$label}</a>";
        }
        echo <<<HTML
<header class="portal-header">
  <div class="portal-header__inner">
    <a href="{$escHome}" class="brand-lockup">
      <div class="brand-crest" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3v18"/><path d="M5 7h14"/><path d="M5 7l-2 6h4l-2-6z"/><path d="M19 7l-2 6h4l-2-6z"/><path d="M8 21h8"/>
        </svg>
      </div>
      <div>
        <div class="brand-title">Court Visitor Management System</div>
        <div class="brand-subtitle">{$escSub}</div>
      </div>
    </a>
    <nav class="portal-nav-links" aria-label="Portal Navigation">{$navHtml}</nav>
  </div>
</header>
HTML;
    }

    public static function renderFooter(string $assetBase, array $extraScripts = []): void
    {
        $base = rtrim($assetBase, '/');
        $escJs = Security::escape($base . '/js/auth.js');
        $extraTags = '';
        foreach ($extraScripts as $scriptPath) {
            $escExtra = Security::escape($base . '/' . ltrim((string) $scriptPath, '/'));
            $extraTags .= "\n<script src=\"{$escExtra}\"></script>";
        }
        echo <<<HTML
<script src="{$escJs}"></script>{$extraTags}
</body>
</html>
HTML;
    }

    public static function renderAdminShellStart(array $user, string $base, string $activePage, string $csrfInput): void
    {
        $isSuper = in_array('SUPER_ADMIN', $user['roles'] ?? [], true);
        $name = Security::escape($user['full_name'] ?? 'Administrator');
        $roleBadge = Security::escape(implode(', ', $user['roles'] ?? []));
        $dashActive = $activePage === 'dashboard' ? ' is-active' : '';
        $visActive = $activePage === 'visitors' ? ' is-active' : '';
        $occActive = $activePage === 'occupancy' ? ' is-active' : '';
        $scanActive = $activePage === 'scans' ? ' is-active' : '';
        $appActive = $activePage === 'approvals' ? ' is-active' : '';
        $saActive = $activePage === 'super-admin' ? ' is-active' : '';
        $escBase = Security::escape($base);

        $superLink = $isSuper
            ? "<a href=\"{$escBase}/admin/super-admin.php\" class=\"admin-nav-item{$saActive}\" style=\"text-decoration:none;\"><span class=\"admin-nav-item__left\">Admin Accounts (Super Admin)</span></a>"
            : '';

        echo <<<HTML
<div class="admin-shell">
  <aside class="admin-sidebar" aria-label="Admin Navigation">
    <div class="admin-brand">
      <div class="brand-crest" style="width:36px; height:36px;" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 3v18"/><path d="M5 7h14"/><path d="M5 7l-2 6h4l-2-6z"/><path d="M19 7l-2 6h4l-2-6z"/><path d="M8 21h8"/></svg>
      </div>
      <div>
        <div style="font-weight:700; font-size:0.9rem;">CVMS Admin</div>
        <div style="font-size:11px; color:#94a3b8;">{$roleBadge}</div>
      </div>
    </div>
    <div>
      <div class="admin-nav-group__title">Administration</div>
      <a href="{$escBase}/admin/dashboard.php" class="admin-nav-item{$dashActive}" style="text-decoration:none;"><span class="admin-nav-item__left">Admin Dashboard (M-13)</span></a>
      <a href="{$escBase}/admin/visitors.php" class="admin-nav-item{$visActive}" style="text-decoration:none;"><span class="admin-nav-item__left">Visitor Approvals &amp; Passes (M-14)</span></a>
      <a href="{$escBase}/admin/occupancy.php" class="admin-nav-item{$occActive}" style="text-decoration:none;"><span class="admin-nav-item__left">Live Occupancy (M-15)</span></a>
      <a href="{$escBase}/admin/scan-history.php" class="admin-nav-item{$scanActive}" style="text-decoration:none;"><span class="admin-nav-item__left">Movements &amp; Police Scans (M-16)</span></a>
      <a href="{$escBase}/admin/approvals.php" class="admin-nav-item{$appActive}" style="text-decoration:none;"><span class="admin-nav-item__left">Police &amp; Employee Approvals</span></a>
      {$superLink}
    </div>
  </aside>
  <div class="admin-workspace">
    <header class="admin-topbar">
      <span style="font-weight:700; color:var(--color-navy-950);">Court Administration Console — {$name}</span>
      <form method="post" action="{$escBase}/auth/logout.php">
        {$csrfInput}
        <input type="hidden" name="redirect_to" value="{$escBase}/admin/login.php">
        <button type="submit" class="cvms-btn cvms-btn--secondary cvms-btn--sm">Sign Out</button>
      </form>
    </header>
    <main class="admin-content">
HTML;
    }

    public static function renderPoliceHeader(array $user, string $base, string $activeTab, string $csrfInput): void
    {
        $escBase = Security::escape($base);
        $name = Security::escape((string) ($user['full_name'] ?? 'Officer'));
        $badge = Security::escape((string) ($user['login_identifier'] ?? ''));
        $gate = Security::escape((string) ($user['active_gate_name'] ?? 'Default Campus Gate'));

        $dashAct = $activeTab === 'dashboard' ? ' is-active' : '';
        $scanAct = $activeTab === 'scanner' ? ' is-active' : '';
        $histAct = $activeTab === 'history' ? ' is-active' : '';

        echo <<<HTML
<header class="police-nav-strip">
  <div class="police-nav-strip__inner">
    <div style="display:flex; align-items:center; gap:12px;">
      <div class="brand-crest" style="width:36px; height:36px;" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      </div>
      <div>
        <div style="font-weight:700; font-size:0.95rem;">Police Gate Security Terminal</div>
        <div style="font-size:12px; color:#cbd5e1;">{$name} (<span class="mono">{$badge}</span>) · Gate: <strong>{$gate}</strong></div>
      </div>
    </div>
    <nav class="police-tabs" aria-label="Police Portal Navigation">
      <a href="{$escBase}/police/dashboard.php" class="police-tab{$dashAct}" style="text-decoration:none;">Dashboard (M-8)</a>
      <a href="{$escBase}/police/scanner.php" class="police-tab{$scanAct}" style="text-decoration:none;">QR Scanner (M-9)</a>
      <a href="{$escBase}/police/scan-history.php" class="police-tab{$histAct}" style="text-decoration:none;">My Scan History (M-12)</a>
      <form method="post" action="{$escBase}/auth/logout.php" style="display:inline;">
        {$csrfInput}
        <input type="hidden" name="redirect_to" value="{$escBase}/police/login.php">
        <button type="submit" class="police-tab">Sign Out</button>
      </form>
    </nav>
  </div>
</header>
HTML;
    }

    public static function renderAdminShellEnd(string $assetBase): void
    {
        echo "</main></div></div>";
        self::renderFooter($assetBase);
    }
}
