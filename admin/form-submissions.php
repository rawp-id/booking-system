<?php
/**
 * admin/form-submissions.php - daftar dan detail jawaban formulir umum.
 */
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
requireAdmin();

use App\Forms;

$formId = (int)($_GET['form_id'] ?? $_POST['form_id'] ?? 0);
$status = (string)($_GET['status'] ?? $_POST['status'] ?? '');
if (!in_array($status, ['', 'new', 'read', 'spam'], true)) {
    $status = '';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;

$forms = Forms::all();
$selectedForm = $formId > 0 ? Forms::get($formId) : null;
if (!$selectedForm) {
    $formId = 0;
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminCsrfValid()) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $action = (string)($_POST['action'] ?? '');
            if ($action === 'delete') {
                Forms::deleteSubmission((int)($_POST['id'] ?? 0));
                $message = 'Submission dihapus.';
            } elseif ($action === 'mark') {
                Forms::markSubmission((int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? 'read'));
                $message = 'Status submission diperbarui.';
            }
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            if ($message !== '') {
                header('Location: form-submissions.php?form_id=' . $formId . '&status=' . urlencode($status) . '&page=' . $page . '&saved=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

/* ---------- Export CSV per formulir ---------- */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!$selectedForm) {
        http_response_code(400);
        echo 'Pilih formulir terlebih dahulu untuk export CSV.';
        exit;
    }
    $exportFields = Forms::fields((int)$selectedForm['id'], false);
    $rows = Forms::submissions((int)$selectedForm['id'], '', 5000, 0);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="submission-' . $selectedForm['form_key'] . '-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out === false) {
        exit;
    }
    fwrite($out, "\xEF\xBB\xBF");
    $header = ['ID', 'Tanggal', 'Status', 'Halaman'];
    foreach ($exportFields as $field) {
        $header[] = (string)$field['label'];
    }
    fputcsv($out, array_map(static function (string $cell): string {
        return preg_match('/^[=+\-@]/', $cell) ? "'" . $cell : $cell;
    }, $header), ',', '"', '');
    $statusLabels = ['new' => 'Baru', 'read' => 'Dibaca', 'spam' => 'Spam'];
    foreach ($rows as $row) {
        $data = Forms::decodeData($row);
        $line = [
            (string)$row['id'],
            (string)$row['created_at'],
            $statusLabels[(string)$row['status']] ?? (string)$row['status'],
            (string)$row['page_url'],
        ];
        foreach ($exportFields as $field) {
            $value = (string)($data[(string)$field['field_key']]['value'] ?? '');
            $line[] = preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
        }
        fputcsv($out, $line, ',', '"', '');
    }
    fclose($out);
    exit;
}

$detail = null;
if (isset($_GET['id'])) {
    $detail = Forms::submission((int)$_GET['id']);
    if ($detail && (string)$detail['status'] === 'new') {
        Forms::markSubmission((int)$detail['id'], 'read');
        $detail['status'] = 'read';
    }
}

$total = Forms::countSubmissions($formId > 0 ? $formId : null, $status);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$submissions = Forms::submissions($formId > 0 ? $formId : null, $status, $perPage, ($page - 1) * $perPage);

$statusLabels = ['new' => 'Baru', 'read' => 'Dibaca', 'spam' => 'Spam'];
$statusClasses = ['new' => 'confirmed', 'read' => 'home', 'spam' => 'cancelled'];
$queryBase = 'form-submissions.php?form_id=' . $formId . '&status=' . urlencode($status);

require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div class="page-head__main">
    <h2>Submission formulir</h2>
    <p class="sub">Semua jawaban yang dikirim pengunjung lewat formulir umum.</p>
  </div>
  <div class="page-head__actions">
    <a class="btn" href="forms.php">← Formulir</a>
    <?php if ($selectedForm): ?>
      <a class="btn" href="<?= h($queryBase . '&export=csv') ?>">Export CSV</a>
      <a class="btn primary" href="form-builder.php?id=<?= (int)$selectedForm['id'] ?>">Susun formulir</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($message || isset($_GET['saved'])): ?>
  <div class="alert ok" role="status">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
    <span><?= h($message ?: 'Perubahan disimpan.') ?></span>
  </div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert err" role="alert">
    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5"></path><path d="M12 16h.01"></path></svg>
    <span><?= h($error) ?></span>
  </div>
<?php endif; ?>

<?php if ($detail): ?>
<section class="panel" id="submission-detail">
  <div class="panel__head">
    <div>
      <h3><?= h($detail['form_name']) ?></h3>
      <div class="muted" style="font-size:12px;margin-top:2px"><?= h(adminDateTime($detail['created_at'])) ?> · #<?= (int)$detail['id'] ?></div>
    </div>
    <span class="spacer"></span>
    <span class="badge <?= h($statusClasses[(string)$detail['status']] ?? 'home') ?>"><?= h($statusLabels[(string)$detail['status']] ?? $detail['status']) ?></span>
    <a class="btn ghost small" href="<?= h($queryBase) ?>">Tutup</a>
  </div>
  <div class="panel__body">
    <?php $detailData = Forms::decodeData($detail); ?>
    <?php if (!$detailData): ?>
      <p class="muted">Tidak ada jawaban tersimpan.</p>
    <?php else: ?>
      <div class="form-grid">
        <?php foreach ($detailData as $item): ?>
          <div class="field field--full">
            <div class="field__label"><?= h($item['label'] ?? '') ?></div>
            <div style="padding:10px 12px;background:#1c1b22;border:1px solid var(--line);border-radius:10px;line-height:1.6;white-space:pre-wrap"><?= nl2br(h((string)($item['value'] ?? ''))) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (!empty($detail['page_url']) || !empty($detail['ip'])): ?>
      <p class="field__hint" style="margin-top:14px">
        <?php if (!empty($detail['page_url'])): ?>Halaman: <code><?= h($detail['page_url']) ?></code><?php endif; ?>
        <?php if (!empty($detail['ip'])): ?> · IP: <code><?= h($detail['ip']) ?></code><?php endif; ?>
      </p>
    <?php endif; ?>
  </div>
  <div class="panel__foot">
    <?php if ((string)$detail['status'] !== 'read'): ?>
      <form method="post">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="action" value="mark">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="form_id" value="<?= $formId ?>">
        <input type="hidden" name="status" value="read">
        <button class="btn small icon" type="submit" title="Tandai sudah dibaca" aria-label="Tandai sudah dibaca"><?= adminActionIcon('check') ?></button>
      </form>
    <?php endif; ?>
    <?php if ((string)$detail['status'] !== 'spam'): ?>
      <form method="post">
        <?= adminCsrfInput() ?>
        <input type="hidden" name="action" value="mark">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="form_id" value="<?= $formId ?>">
        <input type="hidden" name="status" value="spam">
        <button class="btn small icon" type="submit" title="Tandai spam" aria-label="Tandai spam"><?= adminActionIcon('flag') ?></button>
      </form>
    <?php endif; ?>
    <form method="post" data-confirm="Hapus submission ini?" data-confirm-label="Ya, hapus">
      <?= adminCsrfInput() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
      <input type="hidden" name="form_id" value="<?= $formId ?>">
      <button class="btn danger small icon" type="submit" title="Hapus submission" aria-label="Hapus submission"><?= adminActionIcon('trash') ?></button>
    </form>
  </div>
</section>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h3>Daftar submission</h3>
    <span class="spacer"></span>
    <form method="get" class="inline-filter" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <select name="form_id" onchange="this.form.submit()" aria-label="Filter formulir">
        <option value="0">Semua formulir</option>
        <?php foreach ($forms as $formOption): ?>
          <option value="<?= (int)$formOption['id'] ?>" <?= $formId === (int)$formOption['id'] ? 'selected' : '' ?>><?= h($formOption['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status" onchange="this.form.submit()" aria-label="Filter status">
        <option value="">Semua status</option>
        <?php foreach ($statusLabels as $value => $label): ?>
          <option value="<?= h($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn small" type="submit">Terapkan</button></noscript>
    </form>
  </div>

  <?php if (!$submissions): ?>
    <div class="empty-state">
      <div class="empty-state__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16v16H4z"></path><path d="M8 8h8M8 12h8M8 16h5"></path></svg>
      </div>
      <h3>Belum ada submission</h3>
      <p>Jawaban pengunjung akan muncul di sini setelah formulir dipasang di template dan dikirim.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Tanggal</th>
            <th scope="col">Formulir</th>
            <th scope="col">Ringkasan</th>
            <th scope="col">Status</th>
            <th scope="col" style="text-align:right">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($submissions as $submission): ?>
          <tr>
            <td data-label="Tanggal"><?= h(adminDateTime($submission['created_at'])) ?></td>
            <td data-label="Formulir">
              <div class="cell-title"><?= h($submission['form_name']) ?></div>
              <div class="cell-mono"><?= h($submission['form_key']) ?></div>
            </td>
            <td data-label="Ringkasan"><?= h(Forms::submissionSummary($submission)) ?></td>
            <td data-label="Status"><span class="badge <?= h($statusClasses[(string)$submission['status']] ?? 'home') ?>"><?= h($statusLabels[(string)$submission['status']] ?? $submission['status']) ?></span></td>
            <td data-label="Aksi">
              <div class="row-actions">
                <a class="btn small primary icon" href="<?= h($queryBase . '&id=' . (int)$submission['id']) ?>#submission-detail" title="Lihat submission" aria-label="Lihat submission"><?= adminActionIcon('view') ?></a>
                <?php if ((string)$submission['status'] !== 'spam'): ?>
                  <form method="post">
                    <?= adminCsrfInput() ?>
                    <input type="hidden" name="action" value="mark">
                    <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
                    <input type="hidden" name="form_id" value="<?= $formId ?>">
                    <input type="hidden" name="status" value="spam">
                    <button class="btn small icon" type="submit" title="Tandai spam" aria-label="Tandai spam"><?= adminActionIcon('flag') ?></button>
                  </form>
                <?php endif; ?>
                <form method="post" data-confirm="Hapus submission ini?" data-confirm-label="Ya, hapus">
                  <?= adminCsrfInput() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$submission['id'] ?>">
                  <input type="hidden" name="form_id" value="<?= $formId ?>">
                  <button class="btn danger small icon" type="submit" title="Hapus submission" aria-label="Hapus submission"><?= adminActionIcon('trash') ?></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div class="panel__foot" style="justify-content:space-between">
        <span class="muted" style="font-size:12px">Halaman <?= $page ?> dari <?= $pages ?> · <?= $total ?> submission</span>
        <div style="display:flex;gap:8px">
          <?php if ($page > 1): ?><a class="btn small" href="<?= h($queryBase . '&page=' . ($page - 1)) ?>">← Sebelumnya</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn small" href="<?= h($queryBase . '&page=' . ($page + 1)) ?>">Berikutnya →</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
