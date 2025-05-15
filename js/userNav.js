    document.addEventListener('DOMContentLoaded', () => {
        const toggleBtn = document.getElementById('sidenavToggleBtn');
        const body = document.body;
        const SIDENAV_COLLAPSED_KEY = 'sidenavCollapsed';

        function applySidenavState() {
            try {
                const isCollapsed = localStorage.getItem(SIDENAV_COLLAPSED_KEY) === 'true';
                if (window.innerWidth <= 768) { // Adjusted breakpoint to match CSS for hiding sidenav
                    body.classList.remove('sidenav-collapsed'); // Ensure not collapsed if sidenav itself is hidden
                } else if (isCollapsed) {
                    body.classList.add('sidenav-collapsed');
                } else {
                    body.classList.remove('sidenav-collapsed');
                }
            } catch (e) {
                console.warn("Could not access localStorage for sidenav state.", e);
            }
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', () => {
                body.classList.toggle('sidenav-collapsed');
                if (window.innerWidth > 768) { // Only save state if sidenav is potentially visible
                    try {
                        localStorage.setItem(SIDENAV_COLLAPSED_KEY, body.classList.contains('sidenav-collapsed'));
                    } catch (e) {
                        console.warn("Could not save sidenav state to localStorage", e);
                    }
                } else {
                     try { localStorage.removeItem(SIDENAV_COLLAPSED_KEY); } catch(e){}
                }
            });
        }

        applySidenavState();
        window.addEventListener('resize', applySidenavState);
        
        // Search form can submit normally, client-side validation is optional
        // const searchForm = document.getElementById('searchForm');
        // if (searchForm) { /* ... */ }
    });
