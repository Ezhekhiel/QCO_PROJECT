
{{-- AdminLTE lokal --}}
<script src="{{ asset('/js/adminlte.js') }}"></script>

<script>
    const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';

    const Default = {
        scrollbarTheme: 'os-theme-light',
        scrollbarAutoHide: 'leave',
        scrollbarClickScroll: true,
    };

    // Inisialisasi scrollbar setelah library Vite siap
    document.addEventListener('DOMContentLoaded', function () {
        const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);

        if (
            sidebarWrapper &&
            window.OverlayScrollbarsGlobal?.OverlayScrollbars
        ) {
            window.OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
                scrollbars: {
                    theme: Default.scrollbarTheme,
                    autoHide: Default.scrollbarAutoHide,
                    clickScroll: Default.scrollbarClickScroll,
                },
            });
        }
    });

    // Pengaturan tema
    const bodyElement = document.body;
    const toggleButton = document.getElementById('theme-toggle');
    const themeIcon = document.getElementById('theme-icon');

    const savedTheme = localStorage.getItem('qco_theme');
    const defaultTheme = bodyElement.getAttribute('data-bs-theme') || 'dark';
    const initialTheme = savedTheme || defaultTheme;

    function applyTheme(theme) {
        bodyElement.setAttribute('data-bs-theme', theme);
        bodyElement.classList.toggle('iot-dark-page', theme === 'dark');
        localStorage.setItem('qco_theme', theme);

        if (themeIcon) {
            if (theme === 'dark') {
                themeIcon.classList.remove('bi-moon');
                themeIcon.classList.add('bi-sun');
            } else {
                themeIcon.classList.remove('bi-sun');
                themeIcon.classList.add('bi-moon');
            }
        }

        window.dispatchEvent(new CustomEvent('themeChanged', {
            detail: { theme }
        }));
    }

    function toggleTheme() {
        const currentTheme = bodyElement.getAttribute('data-bs-theme');
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        applyTheme(newTheme);
    }

    applyTheme(initialTheme);

    if (toggleButton) {
        toggleButton.addEventListener('click', toggleTheme);
    }

    // Flip card
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.flip-header').forEach(header => {
            header.addEventListener('click', function (e) {
                e.stopPropagation();

                let container = this.closest('.flip-container');

                if (container) {
                    container.classList.toggle('active');
                }
            });
        });
    });

    // Mengumpulkan data form
    function getAllDataFormControl(option) {
        var form = {};

        $('.form-' + option).each(function () {
            var name = $(this).attr('name');
            var value = $(this).val();

            if (name) {
                if (name.endsWith('[]')) {
                    var cleanName = name.replace('[]', '');

                    if (!form[cleanName]) {
                        form[cleanName] = [];
                    }

                    form[cleanName].push(value);
                } else {
                    form[name] = value;
                }
            }
        });

        return form;
    }
</script>
