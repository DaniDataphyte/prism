<script>
    // Filament also initialises these preferences on the projects landing page.
    // Set the workspace default once, then let its native toggle remember changes.
    try {
        if (!localStorage.getItem('prism:workspace-sidebar-initialised')) {
            localStorage.setItem('filament:sidebar:desktop_open', 'false');
            localStorage.setItem('filament:sidebar:open', 'false');
            localStorage.setItem('prism:workspace-sidebar-initialised', 'true');
        }
    } catch {
        // Storage can be unavailable in private browsing.
    }
</script>
