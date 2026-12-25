<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public static function ok(mixed $data, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'message' => $message], $status);
    }

    /** Pages a plain array (the results services return arrays). */
    public static function paged(array $items, int $page, int $perPage): JsonResponse
    {
        $total = count($items);

        return response()->json([
            'data' => array_values(array_slice($items, ($page - 1) * $perPage, $perPage)),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
            'message' => 'OK',
        ]);
    }

    public static function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => $errors], $status);
    }
}
