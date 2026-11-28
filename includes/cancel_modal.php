<?php
/**
 * Shared "Cancel booking" dialog with a required reason.
 * Used by requester/my_bookings.php and admin/bookings.php.
 *
 * A Cancel button opens it with:
 *   <button type="button" data-bs-toggle="modal" data-bs-target="#cancelModal"
 *           data-booking-id="18" data-booking-label="#18 · ENG-102 · Fri, 28 Nov 2026, 13:00–15:00">
 * Set $cancelHint (string) before including it to show a note under the reason box.
 */
$cancelHint = $cancelHint ?? '';
?>
<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="booking_id" id="cancelBookingId" value="">
            <?php foreach (($cancelKeep ?? []) as $k => $v): ?>
                <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
            <?php endforeach; ?>
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="cancelModalTitle"><i class="bi bi-x-circle text-danger me-1"></i> Cancel booking</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3 fw-semibold" id="cancelBookingLabel"></p>
                <label class="form-label" for="cancelReason">Reason for cancelling</label>
                <textarea class="form-control" id="cancelReason" name="cancel_reason" rows="3"
                          minlength="5" maxlength="255" required placeholder="e.g. The meeting has been moved online."></textarea>
                <?php if ($cancelHint !== ''): ?><div class="form-text"><?= h($cancelHint) ?></div><?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep booking</button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-x-circle me-1"></i> Cancel booking</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.getElementById('cancelModal').addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        document.getElementById('cancelBookingId').value = btn.getAttribute('data-booking-id');
        document.getElementById('cancelBookingLabel').textContent = btn.getAttribute('data-booking-label');
        document.getElementById('cancelReason').value = '';
    });
    document.getElementById('cancelModal').addEventListener('shown.bs.modal', function () {
        document.getElementById('cancelReason').focus();
    });
</script>
