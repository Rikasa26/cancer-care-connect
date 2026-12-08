</main> <!-- Closes the <main> tag opened in header.php -->

    <!-- Footer Bar -->
    <footer class="ccc-footer py-4 mt-auto">
        <div class="container d-flex flex-column flex-md-row justify-content-between gap-5 small">
            <div>
                <strong><?= e(defined('APP_NAME') ? APP_NAME : 'Cancer Care Connect') ?></strong> &mdash; HOPE &bull; SUPPORT &bull; TOGETHER<br>
               
            </div>
            <div class="text-md-end">
                National Cancer Helpline: <strong>1938</strong><br>
          
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= url('assets/js/main.js') ?>"></script>
</body>
</html>