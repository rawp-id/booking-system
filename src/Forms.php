<?php
/**
 * src/Forms.php — form builder umum untuk halaman template.
 *
 * Form disusun admin dari panel (drag & drop), lalu ditempelkan di template
 * dengan penanda <div data-cms-form="kunci-form"></div>. Pengiriman form
 * diproses server-side dan jawaban disimpan sebagai JSON per submission.
 */
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/Mailer.php';

use DateTimeImmutable;
use RuntimeException;

class Forms
{
    /** Katalog jenis field yang bisa dipakai di builder. */
    public const FIELD_TYPES = [
        'text' => ['label' => 'Teks singkat', 'group' => 'input', 'input' => 'text', 'max' => 2000],
        'textarea' => ['label' => 'Teks panjang', 'group' => 'input', 'input' => null, 'max' => 5000],
        'email' => ['label' => 'Email', 'group' => 'input', 'input' => 'email', 'max' => 320],
        'tel' => ['label' => 'Telepon / WhatsApp', 'group' => 'input', 'input' => 'tel', 'max' => 40],
        'number' => ['label' => 'Angka', 'group' => 'input', 'input' => 'number', 'max' => 40],
        'url' => ['label' => 'Tautan', 'group' => 'input', 'input' => 'url', 'max' => 500],
        'date' => ['label' => 'Tanggal', 'group' => 'input', 'input' => 'date', 'max' => 10],
        'time' => ['label' => 'Waktu', 'group' => 'input', 'input' => 'time', 'max' => 5],
        'select' => ['label' => 'Dropdown', 'group' => 'choice', 'input' => null, 'max' => 2000],
        'radio' => ['label' => 'Pilihan ganda', 'group' => 'choice', 'input' => null, 'max' => 2000],
        'checkbox' => ['label' => 'Centang', 'group' => 'check', 'input' => 'checkbox', 'max' => 1],
        'consent' => ['label' => 'Persetujuan', 'group' => 'check', 'input' => 'checkbox', 'max' => 1],
        'heading' => ['label' => 'Judul bagian', 'group' => 'layout', 'input' => null, 'max' => 200],
        'paragraph' => ['label' => 'Teks penjelasan', 'group' => 'layout', 'input' => null, 'max' => 1000],
    ];

    private static bool $actionBaseSet = false;
    private static string $actionBase = '';
    private static bool $styleRendered = false;

    /* ===================== katalog ===================== */

    public static function types(): array
    {
        return self::FIELD_TYPES;
    }

    public static function typeLabel(string $type): string
    {
        return (string)(self::FIELD_TYPES[$type]['label'] ?? $type);
    }

    public static function isStatic(string $type): bool
    {
        return in_array($type, ['heading', 'paragraph'], true);
    }

    public static function isChoice(string $type): bool
    {
        return in_array($type, ['select', 'radio'], true);
    }

    public static function isCheck(string $type): bool
    {
        return in_array($type, ['checkbox', 'consent'], true);
    }

    /* ===================== form ===================== */

    /** Semua form bisnis aktif beserta jumlah field/submission. */
    public static function all(): array
    {
        return Db::query(
            'SELECT f.*,
                (SELECT COUNT(*) FROM form_fields ff WHERE ff.form_id = f.id) AS field_count,
                (SELECT COUNT(*) FROM form_submissions fs WHERE fs.form_id = f.id) AS submission_count,
                (SELECT COUNT(*) FROM form_submissions fs WHERE fs.form_id = f.id AND fs.status = \'new\') AS new_count
             FROM forms f
             WHERE f.business_id = :bid
             ORDER BY f.name COLLATE NOCASE, f.id',
            [':bid' => Tenant::id()]
        );
    }

    public static function get(int $id): ?array
    {
        return Db::find('SELECT * FROM forms WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function byKey(string $key, bool $onlyActive = true): ?array
    {
        $sql = 'SELECT * FROM forms WHERE business_id = :bid AND form_key = :key';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        return Db::find($sql, [':bid' => Tenant::id(), ':key' => $key]);
    }

    public static function firstActive(): ?array
    {
        return Db::find(
            'SELECT * FROM forms WHERE business_id = :bid AND is_active = 1 ORDER BY id LIMIT 1',
            [':bid' => Tenant::id()]
        );
    }

    public static function create(array $input): int
    {
        $name = trim((string)($input['name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Nama formulir wajib diisi.');
        }
        $businessId = Tenant::id();
        $requestedKey = trim((string)($input['form_key'] ?? ''));
        if ($requestedKey === '') {
            $requestedKey = $name;
        }
        $key = self::uniqueFormKey($businessId, self::slugKey($requestedKey), null);
        return Db::execute(
            'INSERT INTO forms (business_id, form_key, name, headline, description, submit_label, success_message, notify_email, is_active)
             VALUES (:bid, :form_key, :name, :headline, :description, :submit_label, :success_message, :notify_email, :is_active)',
            [
                ':bid' => $businessId,
                ':form_key' => $key,
                ':name' => $name,
                ':headline' => trim((string)($input['headline'] ?? '')),
                ':description' => trim((string)($input['description'] ?? '')),
                ':submit_label' => self::textOrDefault($input['submit_label'] ?? '', 'Kirim'),
                ':success_message' => self::textOrDefault($input['success_message'] ?? '', 'Terima kasih, pesan Anda sudah kami terima.'),
                ':notify_email' => self::cleanEmail($input['notify_email'] ?? ''),
                ':is_active' => !empty($input['is_active']) ? 1 : 0,
            ]
        );
    }

    public static function update(int $id, array $input): void
    {
        $form = self::get($id);
        if (!$form) {
            throw new RuntimeException('Formulir tidak ditemukan.');
        }
        $name = trim((string)($input['name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Nama formulir wajib diisi.');
        }
        $requestedKey = trim((string)($input['form_key'] ?? ''));
        if ($requestedKey === '') {
            $requestedKey = trim((string)$form['form_key']);
        }
        if ($requestedKey === '') {
            $requestedKey = $name;
        }
        $key = self::uniqueFormKey(Tenant::id(), self::slugKey($requestedKey), $id);
        Db::affect(
            'UPDATE forms SET form_key = :form_key, name = :name, headline = :headline, description = :description,
                submit_label = :submit_label, success_message = :success_message, notify_email = :notify_email,
                is_active = :is_active, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND business_id = :bid',
            [
                ':form_key' => $key,
                ':name' => $name,
                ':headline' => trim((string)($input['headline'] ?? '')),
                ':description' => trim((string)($input['description'] ?? '')),
                ':submit_label' => self::textOrDefault($input['submit_label'] ?? '', 'Kirim'),
                ':success_message' => self::textOrDefault($input['success_message'] ?? '', 'Terima kasih, pesan Anda sudah kami terima.'),
                ':notify_email' => self::cleanEmail($input['notify_email'] ?? ''),
                ':is_active' => !empty($input['is_active']) ? 1 : 0,
                ':id' => $id,
                ':bid' => Tenant::id(),
            ]
        );
    }

    public static function setActive(int $id, bool $active): void
    {
        Db::affect(
            'UPDATE forms SET is_active = :active, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND business_id = :bid',
            [':active' => $active ? 1 : 0, ':id' => $id, ':bid' => Tenant::id()]
        );
    }

    public static function delete(int $id): void
    {
        $form = self::get($id);
        if (!$form) {
            return;
        }
        $pdo = Db::pdo();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            Db::affect('DELETE FROM form_submissions WHERE form_id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
            Db::affect('DELETE FROM form_fields WHERE form_id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
            Db::affect('DELETE FROM forms WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function duplicate(int $id): int
    {
        $form = self::get($id);
        if (!$form) {
            throw new RuntimeException('Formulir tidak ditemukan.');
        }
        $businessId = Tenant::id();
        $newId = Db::execute(
            'INSERT INTO forms (business_id, form_key, name, headline, description, submit_label, success_message, notify_email, is_active)
             VALUES (:bid, :form_key, :name, :headline, :description, :submit_label, :success_message, :notify_email, 0)',
            [
                ':bid' => $businessId,
                ':form_key' => self::uniqueFormKey($businessId, self::slugKey($form['form_key'] . '-salinan'), null),
                ':name' => (string)$form['name'] . ' (salinan)',
                ':headline' => (string)$form['headline'],
                ':description' => (string)$form['description'],
                ':submit_label' => (string)$form['submit_label'],
                ':success_message' => (string)$form['success_message'],
                ':notify_email' => (string)$form['notify_email'],
            ]
        );
        foreach (self::fields($id, false) as $field) {
            Db::execute(
                'INSERT INTO form_fields (business_id, form_id, field_key, type, label, placeholder, help_text, options, required, width, sort_order, is_active)
                 VALUES (:bid, :form_id, :field_key, :type, :label, :placeholder, :help_text, :options, :required, :width, :sort_order, :is_active)',
                [
                    ':bid' => $businessId,
                    ':form_id' => $newId,
                    ':field_key' => (string)$field['field_key'],
                    ':type' => (string)$field['type'],
                    ':label' => (string)$field['label'],
                    ':placeholder' => (string)$field['placeholder'],
                    ':help_text' => (string)$field['help_text'],
                    ':options' => (string)$field['options'],
                    ':required' => (int)$field['required'],
                    ':width' => (string)$field['width'],
                    ':sort_order' => (int)$field['sort_order'],
                    ':is_active' => (int)$field['is_active'],
                ]
            );
        }
        return $newId;
    }

    /* ===================== field ===================== */

    public static function fields(int $formId, bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM form_fields WHERE business_id = :bid AND form_id = :form_id';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return Db::query($sql, [':bid' => Tenant::id(), ':form_id' => $formId]);
    }

    public static function field(int $id): ?array
    {
        return Db::find(
            'SELECT * FROM form_fields WHERE id = :id AND business_id = :bid',
            [':id' => $id, ':bid' => Tenant::id()]
        );
    }

    public static function addField(int $formId, string $type): int
    {
        $form = self::get($formId);
        if (!$form) {
            throw new RuntimeException('Formulir tidak ditemukan.');
        }
        if (!isset(self::FIELD_TYPES[$type])) {
            $type = 'text';
        }
        $label = self::typeLabel($type);
        $sort = Db::count('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM form_fields WHERE form_id = :form_id AND business_id = :bid', [
            ':form_id' => $formId, ':bid' => Tenant::id(),
        ]);
        return Db::execute(
            'INSERT INTO form_fields (business_id, form_id, field_key, type, label, placeholder, options, required, width, sort_order, is_active)
             VALUES (:bid, :form_id, :field_key, :type, :label, \'\', \'\', 0, :width, :sort_order, 1)',
            [
                ':bid' => Tenant::id(),
                ':form_id' => $formId,
                ':field_key' => self::uniqueFieldKey($formId, self::slugFieldKey($label), null),
                ':type' => $type,
                ':label' => $label,
                ':width' => 'full',
                ':sort_order' => $sort,
            ]
        );
    }

    public static function saveField(int $formId, array $input, ?int $id = null): void
    {
        $form = self::get($formId);
        if (!$form) {
            throw new RuntimeException('Formulir tidak ditemukan.');
        }
        $existing = null;
        if ($id !== null) {
            $existing = self::field($id);
            if (!$existing || (int)$existing['form_id'] !== $formId) {
                throw new RuntimeException('Field tidak ditemukan pada formulir ini.');
            }
        }

        $type = (string)($input['type'] ?? 'text');
        if (!isset(self::FIELD_TYPES[$type])) {
            $type = 'text';
        }
        $label = trim((string)($input['label'] ?? ''));
        if ($label === '') {
            throw new RuntimeException('Label field wajib diisi.');
        }
        $options = self::isChoice($type)
            ? implode("\n", self::normalizeOptions((string)($input['options'] ?? '')))
            : '';
        if (self::isChoice($type) && $options === '') {
            throw new RuntimeException('Tambahkan minimal satu opsi untuk field pilihan.');
        }
        $width = (string)($input['width'] ?? 'full');
        if (!in_array($width, ['full', 'half'], true)) {
            $width = 'full';
        }
        if (self::isStatic($type)) {
            $width = 'full';
        }
        $sort = $existing ? (int)$existing['sort_order'] : Db::count(
            'SELECT COALESCE(MAX(sort_order), -1) + 1 FROM form_fields WHERE form_id = :form_id AND business_id = :bid',
            [':form_id' => $formId, ':bid' => Tenant::id()]
        );

        $params = [
            ':bid' => Tenant::id(),
            ':form_id' => $formId,
            ':field_key' => self::uniqueFieldKey($formId, self::slugFieldKey((string)($input['field_key'] ?? ''), $label), $id),
            ':type' => $type,
            ':label' => $label,
            ':placeholder' => trim((string)($input['placeholder'] ?? '')),
            ':help_text' => trim((string)($input['help_text'] ?? '')),
            ':options' => $options,
            ':required' => self::isStatic($type) ? 0 : (!empty($input['required']) ? 1 : 0),
            ':width' => $width,
            ':sort_order' => $sort,
            ':is_active' => !empty($input['is_active']) ? 1 : 0,
        ];

        if ($existing) {
            $params[':id'] = $id;
            Db::affect(
                'UPDATE form_fields SET field_key = :field_key, type = :type, label = :label, placeholder = :placeholder,
                    help_text = :help_text, options = :options, required = :required, width = :width,
                    sort_order = :sort_order, is_active = :is_active, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND business_id = :bid AND form_id = :form_id',
                $params
            );
            return;
        }
        Db::execute(
            'INSERT INTO form_fields (business_id, form_id, field_key, type, label, placeholder, help_text, options,
                required, width, sort_order, is_active)
             VALUES (:bid, :form_id, :field_key, :type, :label, :placeholder, :help_text, :options,
                :required, :width, :sort_order, :is_active)',
            $params
        );
    }

    public static function deleteField(int $id): void
    {
        $field = self::field($id);
        if (!$field) {
            return;
        }
        Db::affect(
            'DELETE FROM form_fields WHERE id = :id AND business_id = :bid AND form_id = :form_id',
            [':id' => $id, ':bid' => Tenant::id(), ':form_id' => (int)$field['form_id']]
        );
        self::resequence((int)$field['form_id']);
    }

    public static function duplicateField(int $id): int
    {
        $field = self::field($id);
        if (!$field) {
            throw new RuntimeException('Field tidak ditemukan.');
        }
        $formId = (int)$field['form_id'];
        $sort = (int)$field['sort_order'] + 1;
        Db::affect(
            'UPDATE form_fields SET sort_order = sort_order + 1 WHERE form_id = :form_id AND business_id = :bid AND sort_order >= :sort',
            [':form_id' => $formId, ':bid' => Tenant::id(), ':sort' => $sort]
        );
        return Db::execute(
            'INSERT INTO form_fields (business_id, form_id, field_key, type, label, placeholder, help_text, options,
                required, width, sort_order, is_active)
             VALUES (:bid, :form_id, :field_key, :type, :label, :placeholder, :help_text, :options,
                :required, :width, :sort_order, :is_active)',
            [
                ':bid' => Tenant::id(),
                ':form_id' => $formId,
                ':field_key' => self::uniqueFieldKey($formId, self::slugFieldKey((string)$field['field_key']), null),
                ':type' => (string)$field['type'],
                ':label' => (string)$field['label'] . ' (salinan)',
                ':placeholder' => (string)$field['placeholder'],
                ':help_text' => (string)$field['help_text'],
                ':options' => (string)$field['options'],
                ':required' => (int)$field['required'],
                ':width' => (string)$field['width'],
                ':sort_order' => $sort,
                ':is_active' => (int)$field['is_active'],
            ]
        );
    }

    public static function moveField(int $formId, int $fieldId, int $direction): void
    {
        $ids = array_map(static fn(array $row): int => (int)$row['id'], self::fields($formId, false));
        $index = array_search($fieldId, $ids, true);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);
        if ($index === false || $target < 0 || $target >= count($ids)) {
            return;
        }
        $tmp = $ids[$index];
        $ids[$index] = $ids[$target];
        $ids[$target] = $tmp;
        self::applyOrder($formId, $ids);
    }

    /** @param int[] $ids */
    public static function reorder(int $formId, array $ids): void
    {
        $owned = array_map(static fn(array $row): int => (int)$row['id'], self::fields($formId, false));
        $ordered = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if (in_array($id, $owned, true) && !in_array($id, $ordered, true)) {
                $ordered[] = $id;
            }
        }
        foreach ($owned as $id) {
            if (!in_array($id, $ordered, true)) {
                $ordered[] = $id;
            }
        }
        self::applyOrder($formId, $ordered);
    }

    /** @param int[] $ids */
    private static function applyOrder(int $formId, array $ids): void
    {
        $stmt = Db::pdo()->prepare('UPDATE form_fields SET sort_order = :sort WHERE id = :id AND form_id = :form_id AND business_id = :bid');
        foreach (array_values($ids) as $index => $id) {
            $stmt->execute([
                ':sort' => $index,
                ':id' => $id,
                ':form_id' => $formId,
                ':bid' => Tenant::id(),
            ]);
        }
    }

    private static function resequence(int $formId): void
    {
        $ids = array_map(static fn(array $row): int => (int)$row['id'], self::fields($formId, false));
        self::applyOrder($formId, $ids);
    }

    /* ===================== render publik ===================== */

    /**
     * Reset penanda CSS per dokumen. Dipanggil renderer di awal setiap
     * halaman agar export statis tetap menyertakan style di semua halaman.
     */
    public static function beginDocument(): void
    {
        self::$styleRendered = false;
    }

    /** Render form untuk penanda data-cms-form. */
    public static function render(string $key): string
    {
        $form = $key === '' ? self::firstActive() : self::byKey($key);
        if (!$form) {
            return '';
        }
        $fields = self::fields((int)$form['id'], true);
        if (!$fields) {
            return '';
        }
        $hasInput = false;
        foreach ($fields as $field) {
            if (!self::isStatic((string)$field['type'])) {
                $hasInput = true;
                break;
            }
        }
        if (!$hasInput) {
            return '';
        }
        if (self::$actionBaseSet && self::$actionBase === '') {
            return self::disabledNotice($form);
        }
        $flash = self::takeFlash((string)$form['form_key']);
        return self::formHtml($form, $fields, $flash, false);
    }

    /** Preview di builder (tanpa sesi, tanpa aksi submit). */
    public static function preview(array $form, ?array $fields = null): string
    {
        $fields = $fields ?? self::fields((int)$form['id'], true);
        return self::formHtml($form, $fields, null, true);
    }

    /**
     * Tentukan basis URL aksi form. Null = ikuti tenant aktif.
     * String kosong = form dinonaktifkan (mis. export statis tanpa server).
     */
    public static function setActionBase(?string $base): void
    {
        if ($base === null) {
            self::$actionBaseSet = false;
            self::$actionBase = '';
            return;
        }
        self::$actionBaseSet = true;
        self::$actionBase = rtrim($base, '/');
    }

    private static function actionUrl(string $key): string
    {
        $path = 'form/' . rawurlencode($key);
        if (self::$actionBaseSet) {
            return self::$actionBase . '/' . $path;
        }
        return Tenant::url($path);
    }

    private static function formHtml(array $form, array $fields, ?array $flash, bool $preview): string
    {
        $key = (string)$form['form_key'];
        $title = trim((string)($form['headline'] ?? '')) ?: (string)$form['name'];
        $description = trim((string)($form['description'] ?? ''));
        $errors = is_array($flash['errors'] ?? null) ? $flash['errors'] : [];
        $old = is_array($flash['old'] ?? null) ? $flash['old'] : [];
        $success = !empty($flash['success']);
        $generalError = (string)($errors['_form'] ?? '');
        $style = self::style();
        $html = $style . '<div class="cms-form' . ($preview ? ' cms-form--preview' : '') . '" id="cms-form-' . self::esc($key) . '">';
        $html .= '<h2 class="cms-form__title">' . self::esc($title) . '</h2>';
        if ($description !== '') {
            $html .= '<p class="cms-form__description">' . nl2br(self::esc($description)) . '</p>';
        }
        if ($success) {
            $html .= '<div class="cms-form__notice cms-form__notice--ok" role="status">'
                . self::esc((string)$form['success_message']) . '</div>';
        }
        if ($generalError !== '') {
            $html .= '<div class="cms-form__notice cms-form__notice--error" role="alert">' . self::esc($generalError) . '</div>';
        }

        if ($preview) {
            $html .= '<div class="cms-form__preview-form">';
        } else {
            $html .= '<form method="post" action="' . self::esc(self::actionUrl($key)) . '" accept-charset="UTF-8" class="cms-form__form">';
            $html .= '<input type="hidden" name="csrf" value="' . self::esc(self::csrfToken()) . '">';
            $html .= '<input type="hidden" name="form_id" value="' . (int)$form['id'] . '">';
            $return = self::currentReturnUrl();
            if ($return !== '') {
                $html .= '<input type="hidden" name="_return" value="' . self::esc($return) . '">';
            }
            $html .= '<div class="cms-form__hp" aria-hidden="true"><label>Website'
                . '<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
        }

        $html .= '<div class="cms-form__grid">';
        foreach ($fields as $field) {
            $html .= self::renderField($field, $old, $errors, $key);
        }
        $html .= '</div>';

        $label = trim((string)($form['submit_label'] ?? '')) ?: 'Kirim';
        if ($preview) {
            $html .= '<button type="button" class="cms-form__submit" disabled>' . self::esc($label) . '</button>';
            $html .= '</div>';
        } else {
            $html .= '<button type="submit" class="cms-form__submit">' . self::esc($label) . '</button>';
            $html .= '</form>';
        }
        $html .= '</div>';
        return $html;
    }

    private static function renderField(array $field, array $old, array $errors, string $formKey): string
    {
        $type = (string)$field['type'];
        if (!isset(self::FIELD_TYPES[$type])) {
            $type = 'text';
        }
        $key = (string)$field['field_key'];
        $label = (string)$field['label'];
        $placeholder = (string)($field['placeholder'] ?? '');
        $help = trim((string)($field['help_text'] ?? ''));
        $width = (string)($field['width'] ?? 'full') === 'half' ? ' half' : '';
        $required = !empty($field['required']) && !self::isStatic($type);
        $value = $old[$key] ?? '';
        $value = is_array($value) ? '' : (string)$value;
        $error = (string)($errors[$key] ?? '');
        $inputId = 'cms-' . preg_replace('/[^a-z0-9_-]+/i', '-', $formKey . '-' . $key);
        $helpId = $inputId . '-help';
        $errorId = $inputId . '-error';
        $describedBy = trim(($help !== '' ? $helpId : '') . ($error !== '' ? ' ' . $errorId : ''));
        $name = 'fields[' . $key . ']';

        if ($type === 'heading') {
            return '<div class="cms-form__field cms-form__field--full cms-form__field--static">'
                . '<h3 class="cms-form__heading">' . self::esc($label) . '</h3>'
                . ($help !== '' ? '<p class="cms-form__help" id="' . self::esc($helpId) . '">' . nl2br(self::esc($help)) . '</p>' : '')
                . '</div>';
        }
        if ($type === 'paragraph') {
            return '<div class="cms-form__field cms-form__field--full cms-form__field--static">'
                . '<p class="cms-form__paragraph">' . nl2br(self::esc($label)) . '</p>'
                . ($help !== '' ? '<p class="cms-form__help" id="' . self::esc($helpId) . '">' . nl2br(self::esc($help)) . '</p>' : '')
                . '</div>';
        }

        $html = '<div class="cms-form__field cms-form__field--' . ($width === ' half' ? 'half' : 'full')
            . ($error !== '' ? ' has-error' : '') . '">';

        if (self::isCheck($type)) {
            $checked = $value !== '' && $value !== '0';
            $html .= '<label class="cms-form__check" for="' . self::esc($inputId) . '">'
                . '<input type="checkbox" id="' . self::esc($inputId) . '" name="' . self::esc($name) . '" value="1"'
                . ($checked ? ' checked' : '') . ($required ? ' required' : '')
                . ($describedBy !== '' ? ' aria-describedby="' . self::esc($describedBy) . '"' : '')
                . '><span>' . self::esc($label) . ($required ? ' <span class="cms-form__req" aria-hidden="true">*</span>' : '') . '</span>'
                . '</label>';
        } elseif ($type === 'radio') {
            $html .= '<fieldset class="cms-form__choice-group">'
                . '<legend>' . self::esc($label) . ($required ? ' <span class="cms-form__req" aria-hidden="true">*</span>' : '') . '</legend>';
            foreach (self::fieldOptions($field) as $i => $option) {
                $optionId = $inputId . '-' . $i;
                $html .= '<label class="cms-form__choice" for="' . self::esc($optionId) . '">'
                    . '<input type="radio" id="' . self::esc($optionId) . '" name="' . self::esc($name) . '" value="' . self::esc($option) . '"'
                    . ($value === $option ? ' checked' : '') . ($required ? ' required' : '') . '>'
                    . '<span>' . self::esc($option) . '</span></label>';
            }
            $html .= '</fieldset>';
        } else {
            $html .= '<label class="cms-form__label" for="' . self::esc($inputId) . '">' . self::esc($label)
                . ($required ? ' <span class="cms-form__req" aria-hidden="true">*</span>' : '')
                . '</label>';
            if ($type === 'textarea') {
                $html .= '<textarea class="cms-form__input cms-form__textarea" id="' . self::esc($inputId) . '" name="' . self::esc($name) . '"'
                    . ($placeholder !== '' ? ' placeholder="' . self::esc($placeholder) . '"' : '')
                    . ' maxlength="5000"' . ($required ? ' required' : '')
                    . ($describedBy !== '' ? ' aria-describedby="' . self::esc($describedBy) . '"' : '')
                    . '>' . self::esc($value) . '</textarea>';
            } elseif ($type === 'select') {
                $html .= '<select class="cms-form__input cms-form__select" id="' . self::esc($inputId) . '" name="' . self::esc($name) . '"'
                    . ($required ? ' required' : '')
                    . ($describedBy !== '' ? ' aria-describedby="' . self::esc($describedBy) . '"' : '') . '>';
                $html .= '<option value="">' . self::esc($placeholder !== '' ? $placeholder : '— Pilih —') . '</option>';
                foreach (self::fieldOptions($field) as $option) {
                    $html .= '<option value="' . self::esc($option) . '"' . ($value === $option ? ' selected' : '') . '>'
                        . self::esc($option) . '</option>';
                }
                $html .= '</select>';
            } else {
                $inputType = (string)(self::FIELD_TYPES[$type]['input'] ?? 'text');
                $html .= '<input class="cms-form__input" id="' . self::esc($inputId) . '" type="' . self::esc($inputType) . '"'
                    . ' name="' . self::esc($name) . '" value="' . self::esc($value) . '"'
                    . ($placeholder !== '' ? ' placeholder="' . self::esc($placeholder) . '"' : '')
                    . ' maxlength="' . (int)(self::FIELD_TYPES[$type]['max'] ?? 2000) . '"'
                    . ($required ? ' required' : '')
                    . ($describedBy !== '' ? ' aria-describedby="' . self::esc($describedBy) . '"' : '')
                    . '>';
            }
        }

        if ($help !== '') {
            $html .= '<p class="cms-form__help" id="' . self::esc($helpId) . '">' . nl2br(self::esc($help)) . '</p>';
        }
        if ($error !== '') {
            $html .= '<p class="cms-form__error" id="' . self::esc($errorId) . '">' . self::esc($error) . '</p>';
        }
        $html .= '</div>';
        return $html;
    }

    private static function style(): string
    {
        if (self::$styleRendered) {
            return '';
        }
        self::$styleRendered = true;
        return <<<'HTML'
<style data-cms-form-style>
:where(.cms-form){--cms-form-gap:16px;--cms-form-accent:var(--accent,#0f766e);--cms-form-accent-ink:#fff;--cms-form-border:rgba(0,0,0,.22);margin:0;color:inherit;font:inherit}
:where(.cms-form__title){margin:0 0 6px;font-size:clamp(1.35rem,2.4vw,1.9rem);line-height:1.2;letter-spacing:-.02em}
:where(.cms-form__description){margin:0 0 22px;opacity:.78;line-height:1.6}
:where(.cms-form__notice){margin:0 0 18px;padding:12px 14px;border-radius:10px;border:1px solid rgba(0,0,0,.12);line-height:1.5}
:where(.cms-form__notice--ok){background:rgba(24,128,72,.1);border-color:rgba(24,128,72,.3)}
:where(.cms-form__notice--error){background:rgba(176,0,32,.08);border-color:rgba(176,0,32,.28)}
:where(.cms-form__grid){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--cms-form-gap)}
:where(.cms-form__field){display:flex;flex-direction:column;gap:6px;min-width:0}
:where(.cms-form__field--full){grid-column:1/-1}
:where(.cms-form__label){font-size:.86rem;font-weight:650;line-height:1.4}
:where(.cms-form__req){color:#c0263c;font-weight:700}
:where(.cms-form__input){width:100%;box-sizing:border-box;min-height:44px;padding:10px 12px;border:1px solid var(--cms-form-border);border-radius:9px;background:rgba(255,255,255,.72);color:inherit;font:inherit;line-height:1.4}
:where(.cms-form__textarea){min-height:130px;resize:vertical}
:where(.cms-form__select){appearance:auto}
:where(.cms-form__input:focus-visible){outline:2px solid var(--cms-form-accent);outline-offset:2px}
:where(.cms-form__help){margin:0;font-size:.78rem;line-height:1.5;opacity:.7}
:where(.cms-form__error){margin:0;font-size:.78rem;line-height:1.5;color:#b00020}
:where(.cms-form__field.has-error .cms-form__input){border-color:#b00020}
:where(.cms-form__check){display:flex;align-items:flex-start;gap:9px;font-size:.9rem;line-height:1.5;cursor:pointer}
:where(.cms-form__check input){margin-top:.25em;flex:0 0 auto}
:where(.cms-form__choice-group){margin:0;padding:0;border:0;display:flex;flex-wrap:wrap;gap:10px 18px}
:where(.cms-form__choice-group legend){padding:0;margin:0 0 4px;font-size:.86rem;font-weight:650;width:100%}
:where(.cms-form__choice){display:inline-flex;align-items:center;gap:7px;font-size:.9rem;cursor:pointer}
:where(.cms-form__heading){margin:12px 0 0;font-size:1.15rem;line-height:1.3}
:where(.cms-form__paragraph){margin:0;line-height:1.65;opacity:.85}
:where(.cms-form__submit){margin-top:20px;display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 20px;border:1px solid var(--cms-form-accent);border-radius:999px;background:var(--cms-form-accent);color:var(--cms-form-accent-ink);font:inherit;font-weight:650;cursor:pointer}
:where(.cms-form__submit:disabled){opacity:.55;cursor:not-allowed}
:where(.cms-form__hp){position:absolute!important;left:-9999px!important;width:1px!important;height:1px!important;overflow:hidden!important}
:where(.cms-form--disabled){padding:16px;border:1px dashed rgba(0,0,0,.25);border-radius:10px;opacity:.75}
@media (max-width:640px){:where(.cms-form__grid){grid-template-columns:1fr}:where(.cms-form__field--half){grid-column:1/-1}}
</style>
HTML;
    }

    private static function disabledNotice(array $form): string
    {
        return self::style()
            . '<div class="cms-form cms-form--disabled" data-cms-form-disabled="1">'
            . '<p><strong>' . self::esc((string)$form['name']) . '</strong> membutuhkan server dinamis. '
            . 'Formulir tidak dikirim dari situs statis.</p></div>';
    }

    /* ===================== pengiriman ===================== */

    /** Proses POST form; mengembalikan URL tujuan redirect (PRG). */
    public static function handleSubmission(array $form, array $post): string
    {
        $key = (string)$form['form_key'];
        $return = self::safeReturn((string)($post['_return'] ?? ''));

        if (!self::csrfValid((string)($post['csrf'] ?? ''))) {
            self::setFlash($key, ['errors' => ['_form' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.']]);
            return $return;
        }
        if (trim((string)($post['website'] ?? '')) !== '') {
            self::setFlash($key, ['success' => true]);
            return $return;
        }

        $now = time();
        $last = (int)($_SESSION['cms_form_last'][$key] ?? 0);
        if ($last > 0 && $now - $last < 2) {
            self::setFlash($key, ['errors' => ['_form' => 'Tunggu beberapa detik sebelum mengirim lagi.']]);
            return $return;
        }
        $_SESSION['cms_form_last'][$key] = $now;

        $fields = self::fields((int)$form['id'], true);
        [$data, $errors, $old] = self::validateSubmission($fields, $post);
        if ($errors) {
            self::setFlash($key, ['errors' => $errors, 'old' => $old]);
            return $return;
        }

        self::storeSubmission($form, $data, $post);
        self::setFlash($key, ['success' => true]);
        return $return;
    }

    /**
     * @param array<int,array> $fields
     * @return array{0: array<string,array>, 1: array<string,string>, 2: array<string,string>}
     */
    private static function validateSubmission(array $fields, array $post): array
    {
        $input = is_array($post['fields'] ?? null) ? $post['fields'] : [];
        $data = [];
        $errors = [];
        $old = [];
        $inputCount = 0;

        foreach ($fields as $field) {
            $type = (string)$field['type'];
            if (!isset(self::FIELD_TYPES[$type])) {
                $type = 'text';
            }
            if (self::isStatic($type)) {
                continue;
            }
            $inputCount++;
            $key = (string)$field['field_key'];
            $label = (string)$field['label'];
            $raw = $input[$key] ?? '';
            if (is_array($raw)) {
                $raw = '';
            }
            $raw = trim((string)$raw);
            $value = $raw;
            if (self::isCheck($type)) {
                $value = $raw !== '' && $raw !== '0' ? 'Ya' : 'Tidak';
                $old[$key] = $value === 'Ya' ? '1' : '';
            } else {
                $old[$key] = $raw;
            }

            if (!empty($field['required'])) {
                if (self::isCheck($type) && $value !== 'Ya') {
                    $errors[$key] = 'Wajib dicentang.';
                    continue;
                }
                if (!self::isCheck($type) && $value === '') {
                    $errors[$key] = 'Wajib diisi.';
                    continue;
                }
            }
            if ($value === '' || (self::isCheck($type) && $value === 'Tidak')) {
                continue;
            }

            $max = (int)(self::FIELD_TYPES[$type]['max'] ?? 2000);
            if (!self::isCheck($type) && mb_strlen($value) > $max) {
                $errors[$key] = 'Maksimal ' . $max . ' karakter.';
                continue;
            }
            if ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$key] = 'Alamat email tidak valid.';
                continue;
            }
            if ($type === 'url' && !filter_var($value, FILTER_VALIDATE_URL)) {
                $errors[$key] = 'URL tidak valid.';
                continue;
            }
            if ($type === 'number' && !is_numeric($value)) {
                $errors[$key] = 'Harus berupa angka.';
                continue;
            }
            if ($type === 'date') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) {
                    $errors[$key] = 'Tanggal tidak valid.';
                    continue;
                }
            }
            if ($type === 'time') {
                if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
                    $errors[$key] = 'Waktu tidak valid.';
                    continue;
                }
            }
            if (self::isChoice($type)) {
                $options = self::fieldOptions($field);
                if ($options && !in_array($value, $options, true)) {
                    $errors[$key] = 'Pilihan tidak valid.';
                    continue;
                }
            }

            $data[$key] = [
                'label' => $label,
                'type' => $type,
                'value' => $value,
            ];
        }

        if ($inputCount === 0) {
            $errors['_form'] = 'Formulir belum memiliki field yang bisa diisi.';
        }
        return [$data, $errors, $old];
    }

    private static function storeSubmission(array $form, array $data, array $post): int
    {
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $id = Db::execute(
            'INSERT INTO form_submissions (business_id, form_id, data, page_url, ip, user_agent, status)
             VALUES (:bid, :form_id, :data, :page_url, :ip, :user_agent, \'new\')',
            [
                ':bid' => Tenant::id(),
                ':form_id' => (int)$form['id'],
                ':data' => $payload ?: '{}',
                ':page_url' => self::safeReturn((string)($post['_return'] ?? ''), ''),
                ':ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                ':user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]
        );
        $email = trim((string)($form['notify_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Mailer::sendFormNotification($form, $data, self::safeReturn((string)($post['_return'] ?? ''), ''));
        }
        return $id;
    }

    /* ===================== submission ===================== */

    public static function submissions(?int $formId = null, string $status = '', int $limit = 50, int $offset = 0): array
    {
        $sql = 'SELECT s.*, f.name AS form_name, f.form_key
                FROM form_submissions s JOIN forms f ON f.id = s.form_id
                WHERE s.business_id = :bid';
        $params = [':bid' => Tenant::id()];
        if ($formId !== null && $formId > 0) {
            $sql .= ' AND s.form_id = :form_id';
            $params[':form_id'] = $formId;
        }
        if (in_array($status, ['new', 'read', 'spam'], true)) {
            $sql .= ' AND s.status = :status';
            $params[':status'] = $status;
        }
        $limit = max(1, min(5000, $limit));
        $offset = max(0, $offset);
        $sql .= " ORDER BY s.created_at DESC, s.id DESC LIMIT {$limit} OFFSET {$offset}";
        return Db::query($sql, $params);
    }

    public static function countSubmissions(?int $formId = null, string $status = ''): int
    {
        $sql = 'SELECT COUNT(*) FROM form_submissions WHERE business_id = :bid';
        $params = [':bid' => Tenant::id()];
        if ($formId !== null && $formId > 0) {
            $sql .= ' AND form_id = :form_id';
            $params[':form_id'] = $formId;
        }
        if (in_array($status, ['new', 'read', 'spam'], true)) {
            $sql .= ' AND status = :status';
            $params[':status'] = $status;
        }
        return Db::count($sql, $params);
    }

    public static function submission(int $id): ?array
    {
        return Db::find(
            'SELECT s.*, f.name AS form_name, f.form_key
             FROM form_submissions s JOIN forms f ON f.id = s.form_id
             WHERE s.id = :id AND s.business_id = :bid',
            [':id' => $id, ':bid' => Tenant::id()]
        );
    }

    public static function markSubmission(int $id, string $status): void
    {
        if (!in_array($status, ['new', 'read', 'spam'], true)) {
            return;
        }
        Db::affect(
            'UPDATE form_submissions SET status = :status WHERE id = :id AND business_id = :bid',
            [':status' => $status, ':id' => $id, ':bid' => Tenant::id()]
        );
    }

    public static function deleteSubmission(int $id): void
    {
        Db::affect('DELETE FROM form_submissions WHERE id = :id AND business_id = :bid', [':id' => $id, ':bid' => Tenant::id()]);
    }

    public static function decodeData(array $submission): array
    {
        $decoded = json_decode((string)($submission['data'] ?? '{}'), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** Ringkasan singkat untuk tabel submissions. */
    public static function submissionSummary(array $submission): string
    {
        $data = self::decodeData($submission);
        foreach ($data as $item) {
            $value = trim((string)($item['value'] ?? ''));
            if ($value !== '') {
                return mb_strimwidth($value, 0, 90, '…');
            }
        }
        return '—';
    }

    /* ===================== API/helper ===================== */

    /** Skema form publik (tanpa data internal). */
    public static function publicSchema(array $form, bool $onlyActive = true): array
    {
        $fields = [];
        foreach (self::fields((int)$form['id'], $onlyActive) as $field) {
            $item = [
                'key' => (string)$field['field_key'],
                'type' => (string)$field['type'],
                'label' => (string)$field['label'],
                'placeholder' => (string)($field['placeholder'] ?? ''),
                'help' => (string)($field['help_text'] ?? ''),
                'required' => (bool)$field['required'],
                'width' => (string)($field['width'] ?? 'full'),
            ];
            if (self::isChoice((string)$field['type'])) {
                $item['options'] = self::fieldOptions($field);
            }
            $fields[] = $item;
        }
        return [
            'key' => (string)$form['form_key'],
            'name' => (string)$form['name'],
            'headline' => (string)$form['headline'],
            'description' => (string)$form['description'],
            'submit_label' => (string)$form['submit_label'],
            'fields' => $fields,
        ];
    }

    public static function fieldOptions(array $field): array
    {
        return self::normalizeOptions((string)($field['options'] ?? ''));
    }

    /** @return string[] */
    public static function normalizeOptions(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($line, $out, true)) {
                $out[] = $line;
            }
        }
        return $out;
    }

    public static function slugKey(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim($text, '-');
        return $text !== '' ? $text : 'form';
    }

    private static function slugFieldKey(string $key, string $fallback = ''): string
    {
        $candidate = trim($key) !== '' ? $key : $fallback;
        $candidate = strtolower(trim($candidate));
        $candidate = preg_replace('/[^a-z0-9]+/', '_', $candidate) ?? '';
        $candidate = trim($candidate, '_');
        return $candidate !== '' ? $candidate : 'field';
    }

    private static function uniqueFormKey(int $businessId, string $base, ?int $ignoreId): string
    {
        $candidate = $base;
        $i = 2;
        while (true) {
            $row = $ignoreId !== null
                ? Db::find('SELECT id FROM forms WHERE business_id = :bid AND form_key = :key AND id != :id', [':bid' => $businessId, ':key' => $candidate, ':id' => $ignoreId])
                : Db::find('SELECT id FROM forms WHERE business_id = :bid AND form_key = :key', [':bid' => $businessId, ':key' => $candidate]);
            if (!$row) {
                return $candidate;
            }
            $candidate = $base . '-' . $i++;
        }
    }

    private static function uniqueFieldKey(int $formId, string $base, ?int $ignoreId): string
    {
        $candidate = $base;
        $i = 2;
        while (true) {
            $row = $ignoreId !== null
                ? Db::find('SELECT id FROM form_fields WHERE form_id = :form_id AND field_key = :key AND id != :id', [':form_id' => $formId, ':key' => $candidate, ':id' => $ignoreId])
                : Db::find('SELECT id FROM form_fields WHERE form_id = :form_id AND field_key = :key', [':form_id' => $formId, ':key' => $candidate]);
            if (!$row) {
                return $candidate;
            }
            $candidate = $base . '_' . $i++;
        }
    }

    private static function textOrDefault(mixed $value, string $default): string
    {
        $value = trim((string)$value);
        return $value !== '' ? $value : $default;
    }

    private static function cleanEmail(mixed $value): string
    {
        $email = trim((string)$value);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email notifikasi tidak valid.');
        }
        return $email;
    }

    private static function currentReturnUrl(): string
    {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        return self::safeReturn($uri, '');
    }

    private static function safeReturn(string $url, ?string $fallback = null): string
    {
        $fallback = $fallback ?? Tenant::url('');
        $url = trim($url);
        if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//')
            || str_contains($url, '\\') || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return $fallback;
        }
        $parts = parse_url($url);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return $fallback;
        }
        return $url;
    }

    /**
     * Token CSRF stateless (HMAC) agar formulir tetap valid saat dirender
     * dari export statis atau dipasang di domain lain tanpa cookie sesi.
     */
    private static function csrfSecret(): string
    {
        $secret = trim((string)env('APP_KEY', ''));
        if ($secret === '') {
            $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
            $secret = hash('sha256', $root . '|' . (string)env('DB_PATH', 'database/bookings.sqlite'));
        }
        return $secret;
    }

    private static function csrfToken(): string
    {
        // Form yang diekspor statis membawa token di HTML. Beri masa berlaku
        // panjang agar situs statis tidak perlu di-export ulang setiap minggu.
        $issuedAt = self::$actionBaseSet && self::$actionBase !== ''
            ? time() + 86400 * 365
            : time();
        $payload = $issuedAt . '.' . bin2hex(random_bytes(8));
        return $payload . '.' . hash_hmac('sha256', $payload, self::csrfSecret());
    }

    private static function csrfValid(string $token): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }
        [$timestamp, $nonce, $signature] = $parts;
        if (!ctype_digit($timestamp) || $timestamp === '' || strlen($nonce) < 8) {
            return false;
        }
        if (time() - (int)$timestamp > 604800) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $timestamp . '.' . $nonce, self::csrfSecret()), $signature);
    }

    private static function setFlash(string $key, array $flash): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION['cms_form_flash'][$key] = $flash;
    }

    private static function takeFlash(string $key): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $flash = $_SESSION['cms_form_flash'][$key] ?? null;
        unset($_SESSION['cms_form_flash'][$key]);
        return is_array($flash) ? $flash : null;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
