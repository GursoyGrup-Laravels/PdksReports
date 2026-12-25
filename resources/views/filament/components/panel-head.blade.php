<link rel="stylesheet" href="{{ asset('css/pdks-panel.css') }}?v={{ @filemtime(public_path('css/pdks-panel.css')) }}">
<script>
    // Telefonda menü sayfanın üstünde açık başlamasın
    if (window.innerWidth < 1024) {
        localStorage.setItem('isOpen', 'false');
    }
</script>
