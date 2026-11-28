<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DamageRepository;
use App\Models\LabRepository;
use App\Services\AuditService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Response;
use App\Support\Session;

final class DamageController extends Controller
{
    private const MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024;
    private const MAX_ATTACHMENTS = 20;

    /** @var array<int,string> */
    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    /** @var array<string,string> */
    private const MIME_TYPES = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private DamageRepository $damages = new DamageRepository(),
        private LabRepository $labs = new LabRepository()
    ) {
    }

    private function assertDamageAccess(): void
    {
        if (!$this->canAny(['damage.view_own', 'damage.view_all'])) {
            throw new HttpException(403, 'You do not have access to damage reports.');
        }
    }

    public function index()
    {
        $this->assertDamageAccess();

        $filters = [
            'status'   => (string) $this->query('status', ''),
            'severity' => (string) $this->query('severity', ''),
        ];
        if (!$this->can('damage.view_all')) {
            // A user who can only view their own reports must never page into
            // other users' damage records.
            $filters['reported_by'] = (int) $this->userId();
        }

        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $result = $this->damages->paginate($filters, $perPage, ($page - 1) * $perPage);
        $paginator = new Paginator($result['items'], (int) $result['total'], $perPage, $page);
        $queryString = http_build_query(array_filter([
            'status'   => $filters['status'],
            'severity' => $filters['severity'],
        ], static fn ($value) => $value !== ''));

        return $this->view('damage/index', [
            'title'           => 'Damage Reports',
            'items'           => $result['items'],
            'total'           => (int) $result['total'],
            'page'            => $page,
            'perPage'         => $perPage,
            'paginator'       => $paginator,
            'queryString'     => $queryString,
            'filters'         => $filters,
            'severitySummary' => $this->openDamageBySeverity(),
        ]);
    }

    /**
     * Open damage grouped by severity, using exactly the same visibility as
     * the damage register itself. This is the dashboard severity card's new
     * home: it appears only when there is something open to show.
     *
     * @return array<string,int>
     */
    private function openDamageBySeverity(): array
    {
        $counts = ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
        $where = ["status IN ('reported','under_review','in_progress')"];
        $params = [];

        if (!$this->can('damage.view_all')) {
            $where[] = 'reported_by = :uid';
            $params['uid'] = (int) $this->userId();
        }

        try {
            $rows = Database::fetchAll(
                'SELECT severity, COUNT(*) AS cnt FROM damage_reports
                  WHERE ' . implode(' AND ', $where) . '
                  GROUP BY severity',
                $params
            );

            foreach ($rows as $row) {
                $severity = (string) ($row['severity'] ?? '');
                if (array_key_exists($severity, $counts)) {
                    $counts[$severity] = (int) ($row['cnt'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep the zeroed summary rather than breaking the register.
        }

        return $counts;
    }

    public function create()
    {
        if (!$this->can('damage.report')) {
            throw new HttpException(403, 'You do not have permission to report damage.');
        }

        $labs = $this->labs->paginate([], 200, 0)['items'];

        return $this->view('damage/create', [
            'title' => 'Report Damage',
            'labs'  => $labs,
        ]);
    }

    public function store()
    {
        if (!$this->can('damage.report')) {
            throw new HttpException(403, 'You do not have permission to report damage.');
        }

        $user = $this->user();
        $uid = $user ? (int) $user['id'] : 0;

        $labId = (int) $this->post('lab_id', 0);
        $lab = $this->labs->find($labId);
        if ($lab === null) {
            Session::flash('error', 'Invalid lab.');

            return $this->redirect('damage.create');
        }

        $uploads = $this->request->uploads('attachments');
        [$attachments, $uploadError] = $this->prepareAttachments($uploads);

        if ($uploadError !== null) {
            Session::flash('error', $uploadError);

            return $this->redirect('damage.create');
        }

        $directory = $this->attachmentDirectory();
        if ($directory === null) {
            return $this->redirect('damage.create');
        }

        $moved = [];

        try {
            $id = Database::transaction(function () use ($attachments, $directory, $lab, $labId, $uid, &$moved): int {
                $id = $this->damages->create([
                    'block_id'      => (int) $lab['block_id'],
                    'lab_id'        => $labId,
                    'title'         => trim((string) $this->post('title', 'Damage report')),
                    'description'   => trim((string) $this->post('description', '')),
                    'severity'      => (string) $this->post('severity', 'medium'),
                    'reported_by'   => $uid,
                    'reported_at'   => gmdate('Y-m-d H:i:s.u'),
                ]);

                foreach ($attachments as $attachment) {
                    $destination = $directory . '/' . $attachment['stored_name'];

                    if (!move_uploaded_file($attachment['tmp_name'], $destination)) {
                        throw new \RuntimeException('An attachment could not be stored.');
                    }

                    $moved[] = $destination;

                    $this->damages->addAttachment($id, [
                        'stored_name'   => $attachment['stored_name'],
                        'original_name' => $attachment['original_name'],
                        'mime_type'     => $attachment['mime_type'],
                        'bytes'         => $attachment['bytes'],
                        'uploaded_by'   => $uid,
                    ]);
                }

                if ($attachments !== []) {
                    AuditService::log(
                        'damage.attachments.added',
                        'damage_report',
                        (string) $id,
                        'Added ' . count($attachments) . ' attachment(s) to damage report #' . $id,
                        ['count' => count($attachments)]
                    );
                }

                return $id;
            });
        } catch (\Throwable $e) {
            // Database changes roll back; remove any files already moved.
            foreach ($moved as $path) {
                @unlink($path);
            }

            Session::flash('error', 'The damage report could not be saved with its attachments. Please try again.');

            return $this->redirect('damage.create');
        }

        Session::flash(
            'success',
            $attachments === []
                ? 'Damage report created.'
                : 'Damage report created with ' . count($attachments) . ' attachment(s).'
        );

        return $this->redirect('damage.show', ['id' => $id]);
    }

    public function show()
    {
        $this->assertDamageAccess();

        $id = (int) $this->param('id');
        $damage = $this->damages->find($id);
        if ($damage === null) {
            throw new HttpException(404, 'Damage report not found.');
        }
        if (!$this->can('damage.view_all') && (int) ($damage['reported_by'] ?? 0) !== (int) $this->userId()) {
            throw new HttpException(403, 'You do not have access to this damage report.');
        }
        $history = $this->damages->history($id);
        $attachments = $this->damages->attachments($id);

        return $this->view('damage/show', [
            'title'       => 'Damage ' . $damage['reference_number'],
            'damage'      => $damage,
            'history'     => $history,
            'attachments' => $attachments,
        ]);
    }

    /**
     * Serve a private damage attachment only to users who can view reports.
     */
    public function attachment()
    {
        $this->assertDamageAccess();

        $damageId = (int) $this->param('id');
        $damage = $this->damages->find($damageId);
        if ($damage === null) {
            throw new HttpException(404, 'Damage report not found.');
        }
        if (!$this->can('damage.view_all') && (int) ($damage['reported_by'] ?? 0) !== (int) $this->userId()) {
            throw new HttpException(403, 'You do not have access to this damage report.');
        }

        $attachmentId = (int) $this->param('attachment');
        $attachment = $this->damages->findAttachment($attachmentId, $damageId);

        if ($attachment === null) {
            throw new HttpException(404, 'Attachment not found.');
        }

        $storedName = (string) $attachment['stored_name'];

        // Only generated, plain image file names can reach the filesystem.
        if (!preg_match('/^[A-Za-z0-9_-]{1,120}\.(?:jpg|jpeg|png|webp)$/i', $storedName)) {
            throw new HttpException(404, 'Attachment not found.');
        }

        $path = STORAGE_PATH . '/uploads/damage/' . $storedName;

        if (!is_file($path)) {
            throw new HttpException(404, 'Attachment not found.');
        }

        $extension = strtolower((string) pathinfo($storedName, PATHINFO_EXTENSION));
        $contentType = self::MIME_TYPES[$extension] ?? 'application/octet-stream';

        $response = Response::text((string) file_get_contents($path), 200)
            ->withHeader('Content-Type', $contentType)
            ->withHeader('Cache-Control', 'private, max-age=3600')
            ->withHeader('X-Content-Type-Options', 'nosniff');

        if ((string) $this->query('download', '') === '1') {
            $filename = $this->safeOriginalName((string) $attachment['original_name']);
            $filename = str_replace(['"', '\\'], '', $filename) ?: ('attachment.' . $extension);
            $response->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        }

        return $response;
    }

    public function updateStatus()
    {
        $id = (int) $this->param('id');
        if (!$this->can('damage.manage')) {
            throw new HttpException(403, 'You do not have permission to manage damage issues.');
        }

        $user = $this->user();
        $uid = $user ? (int) $user['id'] : 0;
        $status = (string) $this->post('status', 'reported');
        $note = trim((string) $this->post('note', '')) ?: null;

        $allowed = ['reported', 'under_review', 'in_progress', 'resolved', 'closed'];
        if (!in_array($status, $allowed, true)) {
            Session::flash('error', 'Invalid status.');

            return $this->redirect('damage.show', ['id' => $id]);
        }

        $this->damages->updateStatus($id, $status, $uid, $note);
        Session::flash('success', 'Status updated.');

        return $this->redirect('damage.show', ['id' => $id]);
    }

    public function assign()
    {
        $id = (int) $this->param('id');
        if (!$this->can('damage.assign')) {
            throw new HttpException(403, 'You do not have permission to assign damage issues.');
        }

        $user = $this->user();
        $uid = $user ? (int) $user['id'] : 0;
        $note = trim((string) $this->post('note', '')) ?: 'Assigned';

        // Update status to under_review/in_progress if not already
        $this->damages->updateStatus($id, 'under_review', $uid, $note);
        Session::flash('success', 'Damage report assigned/updated.');

        return $this->redirect('damage.show', ['id' => $id]);
    }

    /**
     * @param array<int,array{name:string,type:string,tmp_name:string,error:int,size:int}> $uploads
     * @return array{0:array<int,array<string,mixed>>,1:?string}
     */
    private function prepareAttachments(array $uploads): array
    {
        if (count($uploads) > self::MAX_ATTACHMENTS) {
            return [[], 'You can attach at most ' . self::MAX_ATTACHMENTS . ' files.'];
        }

        $prepared = [];

        foreach ($uploads as $file) {
            $label = $this->safeOriginalName($file['name']) ?: 'An attachment';

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $reason = $this->uploadErrorMessage($file['error']);

                return [[], $label . ': ' . $reason];
            }

            if ($file['size'] <= 0) {
                return [[], $label . ' is empty.'];
            }

            if ($file['size'] > self::MAX_ATTACHMENT_BYTES) {
                return [[], $label . ' is larger than 20 MB.'];
            }

            $info = @getimagesize($file['tmp_name']);
            if ($info === false) {
                return [[], $label . ' is not a valid image.'];
            }

            $type = (int) ($info[2] ?? 0);
            if (!isset(self::IMAGE_TYPES[$type])) {
                return [[], $label . ' must be a JPG, PNG or WebP image.'];
            }

            $extension = self::IMAGE_TYPES[$type];
            $prepared[] = [
                'tmp_name'      => $file['tmp_name'],
                'stored_name'   => 'damage-' . bin2hex(random_bytes(12)) . '.' . $extension,
                'original_name' => $this->safeOriginalName($file['name']),
                'mime_type'     => self::MIME_TYPES[$extension],
                'bytes'         => $file['size'],
            ];
        }

        return [$prepared, null];
    }

    private function uploadErrorMessage(int $error): string
    {
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return 'The file is larger than 20 MB.';
        }
        if ($error === UPLOAD_ERR_PARTIAL) {
            return 'The upload was incomplete. Please try again.';
        }
        if ($error === UPLOAD_ERR_NO_TMP_DIR) {
            return 'The server is missing its upload directory.';
        }
        if ($error === UPLOAD_ERR_CANT_WRITE) {
            return 'The server could not write the uploaded file.';
        }

        return 'The upload could not be accepted.';
    }

    private function attachmentDirectory(): ?string
    {
        $directory = STORAGE_PATH . '/uploads/damage';

        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            Session::flash('error', 'The attachment directory could not be prepared.');

            return null;
        }

        if (!is_writable($directory)) {
            Session::flash('error', 'The attachment directory is not writable.');

            return null;
        }

        return $directory;
    }

    private function safeOriginalName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';
        $name = trim($name);

        if (function_exists('mb_substr')) {
            return mb_substr($name, 0, 180, 'UTF-8');
        }

        return substr($name, 0, 180);
    }
}
