<?php
/**
 * Footer Template - PDAM Langsa
 * 
 * Menutup layout utama dan memuat script yang diperlukan.
 * Menyediakan tombol Back to Top dan Toast Container.
 */
?>

  </div><!-- /.main-content -->
</div><!-- /#content -->
</div><!-- /#wrapper -->

<!-- Tombol Kembali ke Atas -->
<button id="backToTop" class="back-to-top" aria-label="Kembali ke atas" title="Kembali ke atas">
  <i class="bi bi-arrow-up"></i>
</button>

<!-- Toast Container -->
<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1100;"></div>

<!-- Bootstrap Bundle JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
<!-- Custom JS -->
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>

<?php if (!empty($extraJs)): ?>
  <?= $extraJs ?>
<?php endif; ?>

</body>
</html>
