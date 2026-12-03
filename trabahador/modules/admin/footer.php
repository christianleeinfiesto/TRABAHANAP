        <!-- ===== PAGE CONTENT ENDS HERE ===== -->
    </div> <!-- .main-content -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Mobile sidebar toggle -->
    <script>
        document.getElementById('menuToggle')?.addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('open');
        });
        // Close sidebar on outside click (mobile)
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('sidebar');
            if (window.innerWidth <= 768 && sidebar.classList.contains('open')) {
                if (!sidebar.contains(e.target) && !e.target.closest('#menuToggle')) {
                    sidebar.classList.remove('open');
                }
            }
        });
    </script>
    <?php if (isset($page_js)) echo $page_js; ?>
</body>
</html>