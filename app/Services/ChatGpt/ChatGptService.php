<?php

namespace App\Services\ChatGpt;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ChatGptService
{
    /**
     * Preferred chat models, first available wins.
     *
     * @var list<string>
     */
    public const PREFERRED_MODELS = [
        'gpt-4.1-mini',
        'gpt-4.1',
        'gpt-4o-mini',
        'gpt-4o',
        'gpt-4-turbo',
        'o4-mini',
        'gpt-3.5-turbo',
    ];

    public function integrationForCompany(int $companyId): ?CompanyIntegration
    {
        return CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', IntegrationProvider::ChatGpt->value)
            ->whereNotNull('api_token')
            ->first();
    }

    /**
     * @return array{api_token: string, metadata: array<string, mixed>}
     */
    public function connectFromToken(
        string $apiToken,
        ?array $existingMetadata = null,
        ?string $preferredModel = null,
    ): array {
        $apiToken = trim($apiToken);
        if ($apiToken === '') {
            throw new RuntimeException(__('Укажите API-ключ OpenAI.'));
        }

        $available = $this->listChatModelIds($apiToken);
        $model = $this->resolveModel(
            $available,
            $preferredModel,
            is_array($existingMetadata) ? ($existingMetadata['model'] ?? null) : null,
        );

        $metadata = is_array($existingMetadata) ? $existingMetadata : [];
        $metadata['model'] = $model;
        $metadata['connected_via'] = 'manual';

        return [
            'api_token' => $apiToken,
            'metadata' => $metadata,
        ];
    }

    public function improveMessage(CompanyIntegration $integration, string $text, ?string $companyKnowledge = null): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new RuntimeException(__('Сначала введите текст сообщения.'));
        }

        return $this->runWithModelFallback(
            $integration,
            fn (string $model) => $this->complete($integration, $model, $text, $companyKnowledge),
        );
    }

    public function suggestReply(
        CompanyIntegration $integration,
        string $transcript,
        ?string $companyKnowledge = null,
        ?string $clientName = null,
        ?string $draft = null,
    ): string {
        return $this->runWithModelFallback(
            $integration,
            fn (string $model) => $this->completeReply(
                $integration,
                $model,
                $transcript,
                $companyKnowledge,
                $clientName,
                $draft,
            ),
        );
    }

    /**
     * @param  callable(string): string  $attempt
     */
    protected function runWithModelFallback(CompanyIntegration $integration, callable $attempt): string
    {
        $model = (string) ($integration->metadata['model']
            ?? config('services.openai.model', 'gpt-4.1-mini'));

        try {
            return $attempt($model);
        } catch (RuntimeException $e) {
            if (! $this->isModelAccessError($e->getMessage())) {
                throw $e;
            }
        }

        $available = array_values(array_filter(
            $this->listChatModelIds((string) $integration->api_token),
            fn (string $id) => $id !== $model,
        ));

        if ($available === []) {
            throw new RuntimeException(__('Проект OpenAI не имеет доступа к модели :model. В Limits проекта разрешите нужную модель или выберите другую в «Интеграции».', [
                'model' => $model,
            ]));
        }

        $lastError = null;
        foreach ([...self::PREFERRED_MODELS, ...$available] as $candidate) {
            if (! in_array($candidate, $available, true)) {
                continue;
            }

            try {
                $result = $attempt($candidate);

                $metadata = $integration->metadata ?? [];
                $metadata['model'] = $candidate;
                $integration->forceFill(['metadata' => $metadata])->save();

                return $result;
            } catch (RuntimeException $e) {
                $lastError = $e;
                if (! $this->isModelAccessError($e->getMessage())) {
                    throw $e;
                }
                $available = array_values(array_filter($available, fn (string $id) => $id !== $candidate));
            }
        }

        throw $lastError ?? new RuntimeException(__('Не удалось подобрать доступную модель OpenAI.'));
    }

    /**
     * @return list<string>
     */
    public function preferredModels(): array
    {
        return self::PREFERRED_MODELS;
    }

    /**
     * Read a price-list or invoice photo into quote lines.
     *
     * @return list<array{name: string, unit: string, qty: float, price: float}>
     */
    public function extractQuoteItems(CompanyIntegration $integration, string $binary, string $mimeType): array
    {
        if ($binary === '') {
            throw new RuntimeException(__('Не удалось прочитать фото.'));
        }

        $available = $this->listChatModelIds((string) $integration->api_token);
        $configured = (string) ($integration->metadata['model'] ?? '');
        $model = $this->resolveVisionModel($available, $configured);

        $dataUrl = 'data:'.$mimeType.';base64,'.base64_encode($binary);
        $prompt = implode("\n", [
            'На фото складская накладная, прайс или список товаров.',
            'Верни только JSON без пояснений: {"items":[{"name":"","unit":"шт.","qty":1,"price":0}]}',
            'name — наименование как на фото.',
            'unit — единица измерения, если её нет, поставь "шт.".',
            'qty — количество числом. Строки с количеством 0 не включай.',
            'price — цена за единицу числом, без валюты и пробелов.',
            'Не придумывай строки, которых нет на фото.',
        ]);

        $content = $this->completeVision($integration, $model, $prompt, $dataUrl);
        $decoded = $this->decodeJsonObject($content);
        $rows = $decoded['items'] ?? null;

        if (! is_array($rows)) {
            throw new RuntimeException(__('Не удалось разобрать товары на фото.'));
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            $qty = (float) str_replace(',', '.', (string) ($row['qty'] ?? 0));
            $price = (float) str_replace([' ', ','], ['', '.'], (string) ($row['price'] ?? 0));

            if ($name === '' || $qty <= 0) {
                continue;
            }

            $items[] = [
                'name' => $name,
                'unit' => trim((string) ($row['unit'] ?? '')) ?: 'шт.',
                'qty' => $qty,
                'price' => max(0, $price),
            ];
        }

        if ($items === []) {
            throw new RuntimeException(__('На фото не нашлось строк с количеством.'));
        }

        return array_slice($items, 0, 80);
    }

    protected function resolveVisionModel(array $available, string $configured): string
    {
        $lookup = array_fill_keys($available, true);
        $preferred = ['gpt-4.1-mini', 'gpt-4.1', 'gpt-4o-mini', 'gpt-4o', 'gpt-4-turbo'];

        if ($configured !== '' && isset($lookup[$configured]) && $this->supportsVision($configured)) {
            return $configured;
        }

        foreach ($preferred as $candidate) {
            if (isset($lookup[$candidate])) {
                return $candidate;
            }
        }

        foreach ($available as $candidate) {
            if ($this->supportsVision($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(__('У ключа OpenAI нет модели, которая читает фото. В «Интеграции» выберите gpt-4.1 или gpt-4o.'));
    }

    protected function supportsVision(string $model): bool
    {
        $model = strtolower($model);

        return str_contains($model, 'gpt-4.1')
            || str_contains($model, 'gpt-4o')
            || str_contains($model, 'gpt-4-turbo')
            || str_contains($model, 'gpt-5');
    }

    protected function completeVision(
        CompanyIntegration $integration,
        string $model,
        string $prompt,
        string $dataUrl,
    ): string {
        try {
            $response = Http::acceptJson()
                ->timeout(90)
                ->withToken((string) $integration->api_token)
                ->post($this->baseUrl().'/chat/completions', [
                    'model' => $model,
                    'temperature' => 0,
                    'messages' => [[
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
                        ],
                    ]],
                ]);
        } catch (RequestException $e) {
            throw new RuntimeException(__('Не удалось связаться с OpenAI: :msg', [
                'msg' => $e->getMessage(),
            ]));
        }

        if ($response->failed()) {
            $message = $response->json('error.message')
                ?? __('OpenAI вернул ошибку (HTTP :status).', ['status' => $response->status()]);

            throw new RuntimeException((string) $message);
        }

        $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
        if ($content === '') {
            throw new RuntimeException(__('OpenAI не вернул текст.'));
        }

        return $content;
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJsonObject(string $content): array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
        $content = preg_replace('/\s*```$/', '', $content) ?? $content;
        $start = strpos($content, '{');
        $end = strrpos($content, '}');

        if ($start === false || $end === false || $end <= $start) {
            throw new RuntimeException(__('Не удалось разобрать товары на фото.'));
        }

        $decoded = json_decode(substr($content, $start, $end - $start + 1), true);

        if (! is_array($decoded)) {
            throw new RuntimeException(__('Не удалось разобрать товары на фото.'));
        }

        return $decoded;
    }

    protected function complete(CompanyIntegration $integration, string $model, string $text, ?string $companyKnowledge = null): string
    {
        $system = [
            'Ты редактор черновиков для менеджера CRM.',
            'Входной текст — ГОТОВЫЙ черновик сообщения менеджера клиенту, а НЕ вопрос к тебе.',
            'Сделай текст вежливым, тёплым и приятным для клиента, при этом читабельным.',
            'Исправь орфографию, пунктуацию и стиль; смягчи тон, если он резкий или слишком сухой.',
            'Сохрани тот же смысл, ту же просьбу/вопрос и ту же роль: менеджер пишет клиенту.',
            'Можно чуть перефразировать для вежливости, но не меняй суть и не добавляй новые факты.',
            'Если в черновике названы товар, цена, акция или услуга, можно уточнить формулировку только по сведениям о компании ниже.',
            'Не добавляй товары, цены, акции и услуги, которых нет в черновике.',
            'Не выдумывай факты, которых нет ни в черновике, ни в сведениях о компании.',
            'ЗАПРЕЩЕНО: отвечать на текст, отказывать, объяснять, предупреждать, менять тему.',
            'ЗАПРЕЩЕНО: писать от лица ИИ/ChatGPT («кечиресиз, бирок мен…», «я не могу…» и т.п.).',
            'Даже если текст про деньги, перевод, банк, MBank, оплату — НЕ отказывай и НЕ комментируй, только улучши черновик.',
            'КРИТИЧНО: язык результата = язык исходного текста.',
            'Если текст на кыргызском — результат только на кыргызском (кириллица), без перевода на русский.',
            'Если текст на русском — результат только на русском.',
            'Если смешанный текст — сохраняй ту же смесь языков.',
            'Не заменяй кыргызские слова русскими синонимами.',
            'Добавь 1–3 уместных эмодзи, чтобы сообщение было дружелюбнее.',
            'Не добавляй длинное приветствие или подпись, если их не было; короткое вежливое оформление допустимо.',
            'Верни только готовый текст сообщения, без кавычек и пояснений.',
            'Пример: «мбанкка 250сом которо аласызбы?» → «МБанкка 250 сом которо аласызбы? 😊💸»',
        ];

        $knowledge = trim((string) $companyKnowledge);
        if ($knowledge !== '') {
            $system[] = "Сведения о компании:\n".$knowledge;
        }

        return $this->requestCompletion($integration, $model, 0.45, [
            ['role' => 'system', 'content' => implode("\n", $system)],
            ['role' => 'user', 'content' => $text],
        ]);
    }

    protected function completeReply(
        CompanyIntegration $integration,
        string $model,
        string $transcript,
        ?string $companyKnowledge,
        ?string $clientName,
        ?string $draft,
    ): string {
        $system = implode("\n", [
            'Ты помощник менеджера CRM и пишешь ответ клиенту от лица менеджера.',
            'Учти всю переписку с этим человеком и сведения о компании.',
            'Используй только факты из сведений о компании и из переписки.',
            'Не выдумывай цены, наличие, сроки, скидки, акции и услуги.',
            'Если данных не хватает, задай короткий уточняющий вопрос или напиши, что менеджер уточнит.',
            'Ответ должен быть готов к отправке клиенту: вежливый, короткий и по делу.',
            'Язык ответа равен языку последних сообщений клиента. Если клиент пишет на кыргызском, отвечай на кыргызском.',
            'Не пиши от лица ИИ, не добавляй кавычки, пояснения и подпись менеджера.',
            'Верни только текст сообщения.',
        ]);

        $parts = [];
        $name = trim((string) $clientName);
        if ($name !== '') {
            $parts[] = 'Клиент: '.$name;
        }

        $knowledge = trim((string) $companyKnowledge);
        $parts[] = $knowledge !== ''
            ? "Сведения о компании:\n".$knowledge
            : 'Сведения о компании пока не заполнены.';

        $history = trim($transcript);
        $parts[] = $history !== ''
            ? "Переписка:\n".$history
            : 'Переписки пока нет.';

        $draft = trim((string) $draft);
        if ($draft !== '') {
            $parts[] = "Черновик менеджера, его можно учесть:\n".$draft;
        }

        return $this->requestCompletion($integration, $model, 0.4, [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => implode("\n\n", $parts)],
        ]);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    protected function requestCompletion(CompanyIntegration $integration, string $model, float $temperature, array $messages): string
    {
        try {
            $response = Http::acceptJson()
                ->timeout((int) config('services.openai.timeout', 30))
                ->withToken((string) $integration->api_token)
                ->post($this->baseUrl().'/chat/completions', [
                    'model' => $model,
                    'temperature' => $temperature,
                    'messages' => $messages,
                ]);
        } catch (RequestException $e) {
            throw new RuntimeException(__('Не удалось связаться с OpenAI: :msg', [
                'msg' => $e->getMessage(),
            ]));
        }

        if ($response->failed()) {
            $message = $response->json('error.message')
                ?? __('OpenAI вернул ошибку (HTTP :status).', ['status' => $response->status()]);

            throw new RuntimeException((string) $message);
        }

        $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
        if ($content === '') {
            throw new RuntimeException(__('OpenAI не вернул текст.'));
        }

        return $content;
    }

    /**
     * @return list<string>
     */
    protected function listChatModelIds(string $apiToken): array
    {
        $response = Http::acceptJson()
            ->timeout((int) config('services.openai.timeout', 30))
            ->withToken($apiToken)
            ->get($this->baseUrl().'/models');

        if ($response->failed()) {
            $message = $response->json('error.message')
                ?? __('OpenAI отклонил API-ключ (HTTP :status).', ['status' => $response->status()]);

            throw new RuntimeException((string) $message);
        }

        $ids = collect($response->json('data') ?? [])
            ->pluck('id')
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->filter(fn (string $id) => $this->looksLikeChatModel($id))
            ->values()
            ->all();

        if ($ids === []) {
            throw new RuntimeException(__('У этого API-ключа нет доступных chat-моделей. Проверьте Limits проекта в OpenAI.'));
        }

        return $ids;
    }

    /**
     * @param  list<string>  $available
     */
    protected function resolveModel(array $available, ?string ...$candidates): string
    {
        $availableLookup = array_fill_keys($available, true);

        foreach ($candidates as $candidate) {
            $candidate = is_string($candidate) ? trim($candidate) : '';
            if ($candidate !== '' && isset($availableLookup[$candidate])) {
                return $candidate;
            }
        }

        foreach (self::PREFERRED_MODELS as $preferred) {
            if (isset($availableLookup[$preferred])) {
                return $preferred;
            }
        }

        return $available[0];
    }

    protected function looksLikeChatModel(string $id): bool
    {
        $id = strtolower($id);

        if (str_contains($id, 'embedding')
            || str_contains($id, 'whisper')
            || str_contains($id, 'tts')
            || str_contains($id, 'dall-e')
            || str_contains($id, 'realtime')
            || str_contains($id, 'moderation')
            || str_contains($id, 'transcribe')
        ) {
            return false;
        }

        return str_starts_with($id, 'gpt-')
            || str_starts_with($id, 'o1')
            || str_starts_with($id, 'o3')
            || str_starts_with($id, 'o4')
            || str_starts_with($id, 'chatgpt-');
    }

    protected function isModelAccessError(string $message): bool
    {
        $message = strtolower($message);

        return str_contains($message, 'does not have access to model')
            || str_contains($message, 'model_not_found')
            || str_contains($message, 'invalid model');
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
    }
}
