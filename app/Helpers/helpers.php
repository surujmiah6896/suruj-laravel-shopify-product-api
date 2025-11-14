<?php

use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * @title - sendResponseWithMessage
 * @params boolean $status
 * @params string $message
 * @params int $code
 * @return jsonResponse
 */
if (!function_exists('sendResponseWithMessage')) {
    function sendResponseWithMessage($status = false, $message = null, $code = 500)
    {
        return response()->json([
            'status' => $status,
            'message' => $message
        ], $code);
    }
}

/**
 * @title - sendResponseWithErrorMessage
 * @params boolean $status
 * @params string $message
 * @params string $error
 * @params int $code
 * @return jsonResponse
 */
if (!function_exists('sendResponseWithErrorMessage')) {
    function sendResponseWithErrorMessage($status = false, $message = null, $error = null, $code = 500)
    {
        return response()->json([
            'status' => $status,
            'message' => $message,
            'error' => $error
        ], $code);
    }
}


/**
 * @title - sendResponseWithData
 * @params sting $dataKey
 * @params any $data
 * @params boolean $status
 * @params string $message
 * @params int $code
 * @return jsonResponse
 */
if (!function_exists('sendResponseWithData')) {
    function sendResponseWithData($dataKey = null, $data = null, $status = false, $message = null, $code = 500)
    {
        return response()->json([
            'status'  => $status,
            'message' => $message,
            $dataKey  => $data ?? [],
        ], $code);
    }
}

/**
 * @title - formatStatus
 * @params string $status
 * @return string
 */
if (!function_exists('formatStatus')) {
    function formatStatus(string $status): string
    {
        return match (strtolower($status)) {
            'active' => 'ACTIVE',
            'draft' => 'DRAFT',
            'archived' => 'ARCHIVED',
            default => 'DRAFT'
        };
    }
}


/**
 * @title - formatGuzzleException
 * @params - RequestException $e
 * @params string $type
 * @return string
 */
if (!function_exists('formatGuzzleException')) {
    function formatGuzzleException(RequestException $e, string $type): string
    {
        $statusCode = $e->getResponse()?->getStatusCode() ?? 'Unknown';
        $message = $e->getMessage();

        return "{$type} (Status: {$statusCode}) - {$message}";
    }
}


/**
 * @title - handleLog
 * @params string $customText
 * @params Exception $exception
 * @params string $mutation
 * @return void
 */
if (!function_exists('handleLog')) {
    function handleLog(string $customText, $exception, ?string $mutation = null):void
    {
        $logData = [
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'exception' => get_class($exception)
        ];

        if ($mutation !== null) {
            $logData['mutation_preview'] = substr($mutation, 0, 200) . '...';
        }

        if (method_exists($exception, 'getCode')) {
            $logData['status_code'] = $exception->getCode();
        }

        Log::error($customText, $logData);
    }
}


/**
 * @title - formatGraphQLErrors
 * @params array $errors
 * @return string
 */
if (!function_exists('formatGraphQLErrors')) {
    function formatGraphQLErrors(array $errors): string
    {
        $errorMessages = array_map(function ($error) {
            return $error['message'] ?? 'Unknown GraphQL error';
        }, $errors);

        return implode('; ', $errorMessages);
    }
}

