<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientFieldDefinition;
use App\Services\Client\ClientFieldService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientFieldDefinitionController extends Controller
{
    public function __construct(
        private ClientFieldService $clientFields,
    ) {}

    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;

        $this->clientFields->ensureDefaultFields($companyId);

        $fields = ClientFieldDefinition::query()
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ClientFieldDefinition $field) => [
                'id' => $field->id,
                'key' => $field->key,
                'label' => $field->label,
                'type' => $field->type,
                'options' => $field->options ?? [],
                'is_required' => $field->is_required,
                'show_in_messenger' => $field->show_in_messenger,
                'sort_order' => $field->sort_order,
                'is_default' => $this->clientFields->isDefaultFieldKey($field->key),
            ]);

        return Inertia::render('ClientFields/Index', [
            'fields' => $fields,
            'pageTitle' => 'Данные клиента',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'key' => 'nullable|string|max:64',
            'type' => 'required|in:text,textarea,number,phone,email,date,select',
            'options' => 'nullable|array',
            'options.*' => 'string|max:120',
            'is_required' => 'boolean',
            'show_in_messenger' => 'boolean',
        ]);

        $this->clientFields->ensureDefaultFields($companyId);

        $key = ClientFieldService::normalizeKey($validated['label'], $validated['key'] ?? null);

        if (ClientFieldDefinition::query()
            ->where('company_id', $companyId)
            ->where('key', $key)
            ->exists()) {
            return back()->withErrors(['key' => __('Поле с таким ключом уже существует.')]);
        }

        $sortOrder = (int) ClientFieldDefinition::query()
            ->where('company_id', $companyId)
            ->max('sort_order') + 1;

        $showInMessenger = (bool) ($validated['show_in_messenger'] ?? false);

        if ($showInMessenger) {
            $this->clientFields->ensureSingleMessengerField($companyId);
        }

        ClientFieldDefinition::query()->create([
            'company_id' => $companyId,
            'key' => $key,
            'label' => $validated['label'],
            'type' => $validated['type'],
            'options' => $validated['type'] === 'select' ? array_values(array_filter($validated['options'] ?? [])) : null,
            'is_required' => (bool) ($validated['is_required'] ?? false),
            'show_in_messenger' => $showInMessenger,
            'sort_order' => $sortOrder,
        ]);

        return back()->with('success', __('Поле добавлено.'));
    }

    public function storeBatch(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'fields' => 'required|array|min:1|max:30',
            'fields.*.label' => 'required|string|max:120',
            'fields.*.key' => 'nullable|string|max:64',
            'fields.*.type' => 'required|in:text,textarea,number,phone,email,date,select',
            'fields.*.options' => 'nullable|array',
            'fields.*.options.*' => 'string|max:120',
            'fields.*.is_required' => 'boolean',
            'fields.*.show_in_messenger' => 'boolean',
        ]);

        $sortOrder = (int) ClientFieldDefinition::query()
            ->where('company_id', $companyId)
            ->max('sort_order');

        $keysInBatch = [];
        $messengerFieldIndex = null;

        foreach ($validated['fields'] as $index => $field) {
            if ((bool) ($field['show_in_messenger'] ?? false)) {
                if ($messengerFieldIndex !== null) {
                    return back()->withErrors([
                        'fields' => __('Только одно поле может отображаться в мессенджере.'),
                    ]);
                }

                $messengerFieldIndex = $index;
            }
        }

        if ($messengerFieldIndex !== null) {
            $this->clientFields->ensureSingleMessengerField($companyId);
        }

        foreach ($validated['fields'] as $index => $field) {
            $key = ClientFieldService::normalizeKey($field['label'], $field['key'] ?? null);

            if (in_array($key, $keysInBatch, true)) {
                return back()->withErrors([
                    "fields.{$index}.key" => __('Ключ «:key» повторяется в форме.', ['key' => $key]),
                ]);
            }

            if (ClientFieldDefinition::query()
                ->where('company_id', $companyId)
                ->where('key', $key)
                ->exists()) {
                return back()->withErrors([
                    "fields.{$index}.key" => __('Поле с ключом «:key» уже существует.', ['key' => $key]),
                ]);
            }

            $keysInBatch[] = $key;
            $sortOrder++;

            ClientFieldDefinition::query()->create([
                'company_id' => $companyId,
                'key' => $key,
                'label' => $field['label'],
                'type' => $field['type'],
                'options' => $field['type'] === 'select'
                    ? array_values(array_filter($field['options'] ?? []))
                    : null,
                'is_required' => (bool) ($field['is_required'] ?? false),
                'show_in_messenger' => $messengerFieldIndex === $index,
                'sort_order' => $sortOrder,
            ]);
        }

        $count = count($validated['fields']);

        return back()->with('success', trans_choice(
            '{1} Поле добавлено.|[2,*] Добавлено полей: :count.',
            $count,
            ['count' => $count],
        ));
    }

    public function update(Request $request, ClientFieldDefinition $clientFieldDefinition): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($clientFieldDefinition->company_id === $companyId, 403);

        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'key' => 'required|string|max:64',
            'type' => 'required|in:text,textarea,number,phone,email,date,select',
            'options' => 'nullable|array',
            'options.*' => 'string|max:120',
            'is_required' => 'boolean',
            'show_in_messenger' => 'boolean',
        ]);

        $key = ClientFieldService::normalizeKey($validated['label'], $validated['key']);

        if ($this->clientFields->isDefaultFieldKey($clientFieldDefinition->key)) {
            $key = $clientFieldDefinition->key;
        }

        abort_if(
            ClientFieldDefinition::query()
                ->where('company_id', $companyId)
                ->where('key', $key)
                ->whereKeyNot($clientFieldDefinition->id)
                ->exists(),
            422,
            __('Поле с таким ключом уже существует.'),
        );

        $showInMessenger = (bool) ($validated['show_in_messenger'] ?? false);

        if ($showInMessenger) {
            $this->clientFields->ensureSingleMessengerField($companyId, $clientFieldDefinition->id);
        }

        $type = $validated['type'];
        if ($clientFieldDefinition->key === ClientFieldService::DEFAULT_PHONE_KEY) {
            $type = 'phone';
        }

        $clientFieldDefinition->update([
            'key' => $key,
            'label' => $validated['label'],
            'type' => $type,
            'options' => $type === 'select' ? array_values(array_filter($validated['options'] ?? [])) : null,
            'is_required' => (bool) ($validated['is_required'] ?? false),
            'show_in_messenger' => $showInMessenger,
        ]);

        return back()->with('success', __('Поле обновлено.'));
    }

    public function destroy(Request $request, ClientFieldDefinition $clientFieldDefinition): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($clientFieldDefinition->company_id === $companyId, 403);

        if ($this->clientFields->isDefaultFieldKey($clientFieldDefinition->key)) {
            return back()->withErrors([
                'field' => __('Поля «Имя / ник», «Телефон» и «Откуда узнал» нельзя удалить.'),
            ]);
        }

        $clientFieldDefinition->delete();

        return back()->with('success', __('Поле удалено.'));
    }

    public function export(Request $request): StreamedResponse
    {
        $companyId = (int) $request->user()->company_id;
        $this->clientFields->ensureDefaultFields($companyId);

        $fields = ClientFieldDefinition::query()
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $clients = Client::query()
            ->where('company_id', $companyId)
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $headers = ['Имя', 'Телефон', 'Почта', 'Заметки'];
        foreach ($fields as $field) {
            $headers[] = $field->label;
        }
        $headers[] = 'Добавлен';

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Клиенты');
        $sheet->fromArray($headers, null, 'A1');

        $lastColumn = $sheet->getHighestColumn();
        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 12,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2F6BFF'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->freezePane('A2');

        $rowNumber = 2;
        foreach ($clients as $client) {
            $custom = is_array($client->custom_fields) ? $client->custom_fields : [];
            $values = [
                (string) ($client->name ?? ''),
                (string) ($client->phone ?? ''),
                (string) ($client->email ?? ''),
                (string) ($client->notes ?? ''),
            ];

            foreach ($fields as $field) {
                $value = $custom[$field->key] ?? '';
                if (is_array($value)) {
                    $value = implode(', ', $value);
                }
                $values[] = (string) $value;
            }

            $values[] = $client->created_at?->format('d.m.Y') ?? '';

            $column = 'A';
            foreach ($values as $index => $value) {
                $cell = $column.$rowNumber;
                if ($index === 1) {
                    $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
                $column++;
            }

            if ($rowNumber % 2 === 0) {
                $sheet->getStyle('A'.$rowNumber.':'.$lastColumn.$rowNumber)->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F3F6FB'],
                    ],
                ]);
            }

            $rowNumber++;
        }

        $lastRow = max(1, $rowNumber - 1);
        $sheet->getStyle('A1:'.$lastColumn.$lastRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'E2E8F0'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
        $sheet->setAutoFilter('A1:'.$lastColumn.$lastRow);

        $widths = [28, 18, 28, 36];
        foreach ($fields as $field) {
            $widths[] = max(16, min(32, mb_strlen($field->label) + 4));
        }
        $widths[] = 14;

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }

        $filename = 'clients-'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
