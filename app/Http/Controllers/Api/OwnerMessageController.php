<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerMessageRequest;
use App\Jobs\SendOwnerMessage;
use App\Models\OwnerMessage;
use App\Services\OwnerMessages\OwnerMessageService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Сообщения и напоминания владельцу в Telegram: поставить, посмотреть очередь, отменить.
 * Отправляет сервер — компьютер владельца для этого не нужен.
 */
class OwnerMessageController extends Controller
{
    public function __construct(
        private readonly OwnerMessageService $messages,
        private readonly Dispatcher $queue,
    ) {}

    public function index(): JsonResponse
    {
        return new JsonResponse([
            'data' => $this->messages->pending()->map(fn (OwnerMessage $m): array => $this->present($m))->values(),
        ]);
    }

    public function store(OwnerMessageRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $message = $this->messages->create(
            $request->text(),
            $file instanceof UploadedFile ? $file : null,
            $request->fileName(),
            $request->sendAt(),
        );

        if ($message->send_at->lessThanOrEqualTo(Carbon::now())) {
            $this->queue->dispatch(new SendOwnerMessage($message->id));
        }

        return new JsonResponse($this->present($message), JsonResponse::HTTP_CREATED);
    }

    public function destroy(OwnerMessage $ownerMessage): JsonResponse
    {
        if (! $this->messages->cancel($ownerMessage)) {
            return new JsonResponse(['message' => 'Уже отправлено — отменить нельзя.'], JsonResponse::HTTP_CONFLICT);
        }

        return new JsonResponse(null, JsonResponse::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(OwnerMessage $m): array
    {
        return [
            'id' => $m->id,
            'text' => $m->text !== null ? Str::limit($m->text, 200) : null,
            'file_name' => $m->file_name,
            'send_at' => $m->send_at->toIso8601String(),
            'attempts' => $m->attempts,
            'last_error' => $m->last_error,
        ];
    }
}
