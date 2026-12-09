<?php

namespace App\Http\Controllers;

use App\Models\MessengerMessage;
use App\Models\MessengerQuickReply;
use App\Models\MessengerQuickReplyFolder;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Messenger\MessengerQuickReplyImportService;
use App\Services\Meta\MetaAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessengerQuickReplyController extends Controller
{
    public function __construct(
        private MessengerQuickReplyImportService $importService,
        private ChatDistributionService $chatDistribution,
        private MetaAttachmentService $metaAttachments,
    ) {}

    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;

        $folders = MessengerQuickReplyFolder::query()
            ->where('company_id', $companyId)
            ->withCount('quickReplies')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (MessengerQuickReplyFolder $folder) => [
                'id' => $folder->id,
                'name' => $folder->name,
                'sort_order' => $folder->sort_order,
                'replies_count' => (int) $folder->quick_replies_count,
            ]);

        $quickReplies = MessengerQuickReply::query()
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (MessengerQuickReply $item) => $this->mapForFrontend($item));

        return Inertia::render('Messenger/QuickReplies', [
            'folders' => $folders,
            'quickReplies' => $quickReplies,
        ]);
    }

    public function storeFolder(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'name' => 'required|string|max:120',
        ]);

        $sortOrder = (int) MessengerQuickReplyFolder::query()
            ->where('company_id', $companyId)
            ->max('sort_order') + 1;

        MessengerQuickReplyFolder::query()->create([
            'company_id' => $companyId,
            'name' => trim($validated['name']),
            'sort_order' => $sortOrder,
        ]);

        return back()->with('success', __('Папка создана.'));
    }

    public function updateFolder(Request $request, MessengerQuickReplyFolder $folder): RedirectResponse
    {
        abort_unless($folder->company_id === (int) $request->user()->company_id, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
        ]);

        $folder->update([
            'name' => trim($validated['name']),
        ]);

        return back()->with('success', __('Папка переименована.'));
    }

    public function destroyFolder(Request $request, MessengerQuickReplyFolder $folder): RedirectResponse
    {
        abort_unless($folder->company_id === (int) $request->user()->company_id, 403);

        $folder->delete();

        return back()->with('success', __('Папка удалена. Шаблоны перенесены в «Без папки».'));
    }

    public function move(Request $request, MessengerQuickReply $quickReply): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($quickReply->company_id === $companyId, 403);

        $validated = $request->validate([
            'folder_id' => [
                'nullable',
                'integer',
                Rule::exists('messenger_quick_reply_folders', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId),
                ),
            ],
        ]);

        $folderId = array_key_exists('folder_id', $validated) && $validated['folder_id'] !== null
            ? (int) $validated['folder_id']
            : null;

        $sortOrder = (int) MessengerQuickReply::query()
            ->where('company_id', $companyId)
            ->when(
                $folderId === null,
                fn ($q) => $q->whereNull('folder_id'),
                fn ($q) => $q->where('folder_id', $folderId),
            )
            ->max('sort_order') + 1;

        $quickReply->update([
            'folder_id' => $folderId,
            'sort_order' => $sortOrder,
        ]);

        return back()->with('success', __('Шаблон перемещён.'));
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $type = (string) $request->input('type', 'text');

        $validated = $request->validate([
            'type' => 'required|in:text,audio,image,file,link',
            'title' => 'required|string|max:120',
            'body' => 'nullable|string|max:2000',
            'attachment' => 'nullable|file|max:16384',
            'folder_id' => [
                'nullable',
                'integer',
                Rule::exists('messenger_quick_reply_folders', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId),
                ),
            ],
        ]);

        if ($type === 'text' && trim((string) ($validated['body'] ?? '')) === '') {
            return back()->withErrors(['body' => __('Укажите текст шаблона.')]);
        }

        if ($type === 'link' && ! $this->containsLink((string) ($validated['body'] ?? ''))) {
            return back()->withErrors(['body' => __('Напишите текст и ссылку, например: Наш сайт: erfox.ru')]);
        }

        if (in_array($type, ['audio', 'image', 'file'], true) && ! $request->hasFile('attachment')) {
            return back()->withErrors(['attachment' => __('Загрузите файл для шаблона.')]);
        }

        $folderId = array_key_exists('folder_id', $validated) && $validated['folder_id'] !== null
            ? (int) $validated['folder_id']
            : null;

        $sortOrder = (int) MessengerQuickReply::query()
            ->where('company_id', $companyId)
            ->when(
                $folderId === null,
                fn ($q) => $q->whereNull('folder_id'),
                fn ($q) => $q->where('folder_id', $folderId),
            )
            ->max('sort_order') + 1;

        $attachmentMeta = in_array($type, ['audio', 'image', 'file'], true)
            ? $this->storeAttachment($request->file('attachment'), $companyId, $type)
            : [
                'attachment_path' => null,
                'attachment_mime' => null,
                'attachment_name' => null,
            ];

        MessengerQuickReply::query()->create([
            'company_id' => $companyId,
            'folder_id' => $folderId,
            'type' => $type,
            'title' => $validated['title'],
            'body' => $validated['body'] ?? null,
            'sort_order' => $sortOrder,
            ...$attachmentMeta,
        ]);

        return back()->with('success', __('Быстрый ответ добавлен.'));
    }

    public function storeFromMessage(Request $request, MessengerMessage $message): RedirectResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($message->company_id === $companyId, 403);

        $conversation = $message->conversation()->firstOrFail();
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $validated = $request->validate([
            'title' => 'required|string|max:120',
        ]);

        $title = ltrim(trim($validated['title']), "/ \t");
        if ($title === '') {
            return back()->withErrors(['title' => __('Укажите название шаблона.')]);
        }

        $body = trim((string) ($message->body ?? ''));
        $attachments = $message->normalizedAttachments();
        $firstAttachment = collect($attachments)->first(fn ($item) => is_array($item));

        $type = 'text';
        if ($body === '' && is_array($firstAttachment)) {
            $attachmentType = (string) ($firstAttachment['type'] ?? '');
            if (in_array($attachmentType, ['image', 'audio'], true)) {
                $type = $attachmentType;
            }
        }

        if ($type === 'text' && $body === '') {
            return back()->withErrors([
                'title' => __('В этом сообщении нет текста для быстрого ответа.'),
            ]);
        }

        $attachmentMeta = [
            'attachment_path' => null,
            'attachment_mime' => null,
            'attachment_name' => null,
        ];

        if (in_array($type, ['image', 'audio'], true)) {
            try {
                $attachmentMeta = $this->copyMessageAttachment($firstAttachment, $companyId, $type);
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'title' => __('Не удалось сохранить вложение: :msg', ['msg' => $e->getMessage()]),
                ]);
            }
        }

        $sortOrder = (int) MessengerQuickReply::query()
            ->where('company_id', $companyId)
            ->whereNull('folder_id')
            ->max('sort_order') + 1;

        MessengerQuickReply::query()->create([
            'company_id' => $companyId,
            'folder_id' => null,
            'type' => $type,
            'title' => $title,
            'body' => $body !== '' ? $body : null,
            'sort_order' => $sortOrder,
            ...$attachmentMeta,
        ]);

        return back()->with('success', __('Сообщение добавлено в быстрые ответы как /:title', [
            'title' => $title,
        ]));
    }

    public function update(Request $request, MessengerQuickReply $quickReply): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($quickReply->company_id === $companyId, 403);

        $type = (string) $request->input('type', $quickReply->type);

        $validated = $request->validate([
            'type' => 'required|in:text,audio,image,file,link',
            'title' => 'required|string|max:120',
            'body' => 'nullable|string|max:2000',
            'attachment' => 'nullable|file|max:16384',
            'folder_id' => [
                'nullable',
                'integer',
                Rule::exists('messenger_quick_reply_folders', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId),
                ),
            ],
        ]);

        if ($type === 'text' && trim((string) ($validated['body'] ?? '')) === '') {
            return back()->withErrors(['body' => __('Укажите текст шаблона.')]);
        }

        if ($type === 'link' && ! $this->containsLink((string) ($validated['body'] ?? ''))) {
            return back()->withErrors(['body' => __('Напишите текст и ссылку, например: Наш сайт: erfox.ru')]);
        }

        if (in_array($type, ['audio', 'image', 'file'], true)
            && ! $request->hasFile('attachment')
            && ! ($quickReply->attachment_path && $quickReply->type === $type)) {
            return back()->withErrors(['attachment' => __('Загрузите файл для шаблона.')]);
        }

        $attachmentMeta = [];
        if ($request->hasFile('attachment')) {
            $this->deleteAttachment($quickReply);
            $attachmentMeta = $this->storeAttachment($request->file('attachment'), $quickReply->company_id, $type);
        } elseif (in_array($type, ['text', 'link'], true)) {
            $this->deleteAttachment($quickReply);
            $attachmentMeta = [
                'attachment_path' => null,
                'attachment_mime' => null,
                'attachment_name' => null,
            ];
        }

        $folderId = array_key_exists('folder_id', $validated)
            ? ($validated['folder_id'] !== null ? (int) $validated['folder_id'] : null)
            : $quickReply->folder_id;

        $quickReply->update([
            'type' => $type,
            'title' => $validated['title'],
            'body' => $validated['body'] ?? null,
            'folder_id' => $folderId,
            ...$attachmentMeta,
        ]);

        return back()->with('success', __('Быстрый ответ обновлён.'));
    }

    public function destroy(Request $request, MessengerQuickReply $quickReply): RedirectResponse
    {
        abort_unless($quickReply->company_id === (int) $request->user()->company_id, 403);

        $this->deleteAttachment($quickReply);
        $quickReply->delete();

        return back()->with('success', __('Быстрый ответ удалён.'));
    }

    public function import(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
        ]);

        $path = $validated['file']->getRealPath();
        if (! is_string($path) || $path === '') {
            return back()->withErrors(['file' => __('Не удалось прочитать файл.')]);
        }

        try {
            $result = $this->importService->importFromSpreadsheet($path, $companyId);
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        if ($result['imported'] === 0) {
            return back()->withErrors(['file' => __('Не найдено строк для импорта. Проверьте формат: колонка A — название, B — текст.')]);
        }

        return back()->with(
            'success',
            __('Импортировано шаблонов: :count', ['count' => $result['imported']]),
        );
    }

    public function sample(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $path = tempnam(sys_get_temp_dir(), 'qr_sample_');
            if ($path === false) {
                throw new \RuntimeException(__('Не удалось создать файл.'));
            }

            try {
                $this->importService->writeSampleToPath($path);
                echo (string) file_get_contents($path);
            } finally {
                @unlink($path);
            }
        }, 'quick-replies-sample.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function attachment(Request $request, MessengerQuickReply $quickReply): BinaryFileResponse
    {
        abort_unless($quickReply->company_id === (int) $request->user()->company_id, 403);
        abort_unless($quickReply->attachment_path, 404);

        $path = Storage::disk('local')->path($quickReply->attachment_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $quickReply->attachment_mime ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * @return array{id: int, folder_id: ?int, title: string, type: string, body: ?string, attachment_url: ?string, attachment_mime: ?string, attachment_name: ?string}
     */
    protected function mapForFrontend(MessengerQuickReply $item): array
    {
        return [
            'id' => $item->id,
            'folder_id' => $item->folder_id,
            'title' => $item->title,
            'type' => $item->type,
            'body' => $item->body,
            'attachment_url' => $item->attachment_path
                ? route('messenger.quick-replies.attachment', $item)
                : null,
            'attachment_mime' => $item->attachment_mime,
            'attachment_name' => $item->attachment_name,
        ];
    }

    /**
     * @return array{attachment_path: string, attachment_mime: string, attachment_name: string}
     */
    protected function storeAttachment(?UploadedFile $file, int $companyId, string $type): array
    {
        if (! $file) {
            return [
                'attachment_path' => '',
                'attachment_mime' => '',
                'attachment_name' => '',
            ];
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: ($type === 'audio' ? 'm4a' : ($type === 'file' ? 'bin' : 'jpg')));
        if (in_array($extension, ['php', 'phtml', 'exe', 'bat', 'cmd', 'js', 'html', 'htm', 'svg', 'msi'], true)) {
            throw ValidationException::withMessages([
                'attachment' => __('Этот тип файла нельзя прикрепить.'),
            ]);
        }
        $filename = Str::uuid().'.'.$extension;
        $directory = "quick-replies/{$companyId}";

        $path = $file->storeAs($directory, $filename, 'local');

        return [
            'attachment_path' => $path,
            'attachment_mime' => $file->getMimeType() ?? 'application/octet-stream',
            'attachment_name' => $file->getClientOriginalName() ?: $filename,
        ];
    }

    protected function containsLink(string $value): bool
    {
        $text = trim($value);
        if ($text === '') {
            return false;
        }

        return preg_match(
            '~(?:https?://|www\.)\S+|(?<![\w@])(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}(?:/\S*)?~iu',
            $text,
        ) === 1;
    }

    protected function deleteAttachment(MessengerQuickReply $quickReply): void
    {
        if ($quickReply->attachment_path) {
            Storage::disk('local')->delete($quickReply->attachment_path);
        }
    }

    /**
     * @param  array<string, mixed>  $attachment
     * @return array{attachment_path: string, attachment_mime: string, attachment_name: string}
     */
    protected function copyMessageAttachment(
        array $attachment,
        int $companyId,
        string $type,
    ): array {
        $sourcePath = null;
        $storagePath = (string) ($attachment['storage_path'] ?? '');
        if ($storagePath !== '') {
            $sourcePath = $this->metaAttachments->resolveLocalStoragePath($storagePath);
        }

        if (! $sourcePath) {
            throw new \RuntimeException(__('Файл сообщения недоступен. Нажмите «Обновить» в списке чатов и попробуйте снова.'));
        }

        $originalName = (string) ($attachment['name'] ?? basename($sourcePath));
        $extension = pathinfo($originalName, PATHINFO_EXTENSION)
            ?: pathinfo($sourcePath, PATHINFO_EXTENSION)
            ?: ($type === 'audio' ? 'm4a' : 'jpg');
        $filename = Str::uuid().'.'.strtolower($extension);
        $directory = "quick-replies/{$companyId}";
        $targetRelative = $directory.'/'.$filename;

        Storage::disk('local')->makeDirectory($directory);
        $copied = copy($sourcePath, Storage::disk('local')->path($targetRelative));
        if (! $copied) {
            throw new \RuntimeException(__('Не удалось скопировать файл.'));
        }

        return [
            'attachment_path' => $targetRelative,
            'attachment_mime' => (string) ($attachment['mime_type']
                ?? $this->metaAttachments->mimeTypeForPath($sourcePath)
                ?? 'application/octet-stream'),
            'attachment_name' => $originalName !== '' ? $originalName : $filename,
        ];
    }
}
