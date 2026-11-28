</main>
<footer class="app-footer">
    <div class="container-xl d-flex justify-content-between">
        <span>Campus Room Booking System &middot; DBMS Final Project</span>
        <span><?= h(date('l, j F Y')) ?></span>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($extraScripts)) echo $extraScripts; ?>
</body>
</html>
