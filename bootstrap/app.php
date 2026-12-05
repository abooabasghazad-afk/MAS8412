<?php

use App\Exceptions\AppError;
use App\Exceptions\RateLimitExceededError;
use App\Http\Middleware\ApiRateLimitMiddleware;
use App\Http\Middleware\AuthenticateMas;
use App\Http\Middleware\AuthenticateSpeakerDevice;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\MasCsrfMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SetMasLocale;
use App\Support\I18n;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Broadcasting\BroadcastServiceProvider;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Cookie\CookieServiceProvider;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Providers\ConsoleSupportServiceProvider;
use Illuminate\Foundation\Providers\FoundationServiceProvider;
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pagination\PaginationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Redis\RedisServiceProvider;
use Illuminate\Auth\Passwords\PasswordResetServiceProvider;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        AppServiceProvider::class,
        AuthServiceProvider::class,
        BroadcastServiceProvider::class,
        BusServiceProvider::class,
        CacheServiceProvider::class,
        ConsoleSupportServiceProvider::class,
        CookieServiceProvider::class,
        DatabaseServiceProvider::class,
        EncryptionServiceProvider::class,
        FilesystemServiceProvider::class,
        FoundationServiceProvider::class,
        HashServiceProvider::class,
        MailServiceProvider::class,
        NotificationServiceProvider::class,
        PaginationServiceProvider::class,
        PipelineServiceProvider::class,
        QueueServiceProvider::class,
        RedisServiceProvider::class,
        PasswordResetServiceProvider::class,
        SessionServiceProvider::class,
        TranslationServiceProvider::class,
        ValidationServiceProvider::class,
        ViewServiceProvider::class,
    ], withBootstrapProviders: false)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::middleware('api')->group(base_path('routes/health.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(SetMasLocale::class);
        $middleware->append(SecurityHeadersMiddleware::class);
        $middleware->append(MasCsrfMiddleware::class);
        $middleware->append(ApiRateLimitMiddleware::class);
        $middleware->alias([
            'mas.auth' => AuthenticateMas::class,
            'mas.admin' => EnsureAdmin::class,
            'mas.speaker' => AuthenticateSpeakerDevice::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AppError $e, Request $request) {
            $body = $e->toArray();
            $body['error']['message'] = I18n::translate($body['error']['message'], $body['error']['code']);
            $response = response()->json($body, $e->statusCode);
            if ($e instanceof RateLimitExceededError) {
                $response->headers->set('Retry-After', (string) $e->retryAfterSeconds);
            }
            return $response;
        });
        $exceptions->render(function (ValidationException $e, Request $request) {
            $errors = $e->errors();
            $firstField = $errors === [] ? null : array_key_first($errors);
            $firstMessage = $firstField !== null
                ? (string) ($errors[$firstField][0] ?? 'ورودی نامعتبر است.')
                : 'ورودی نامعتبر است.';
            $safeErrors = [];
            foreach ($errors as $field => $messages) {
                foreach ((array) $messages as $message) {
                    $safeErrors[] = [
                        'type' => 'validation_error',
                        'loc' => ['body', (string) $field],
                        'msg' => (string) $message,
                    ];
                }
            }
            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => I18n::translate("اطلاعات ارسالی نامعتبر است: {$firstMessage}", 'VALIDATION_ERROR'),
                    'details' => [
                        'field' => $firstField !== null ? "body -> {$firstField}" : '',
                        'errors' => $safeErrors,
                    ],
                ],
            ], 400);
        });
        $exceptions->render(function (QueryException $e, Request $request) {
            $sqlState = (string) $e->getCode();
            if (str_starts_with($sqlState, '23')) {
                return response()->json([
                    'ok' => false,
                    'error' => [
                        'code' => 'DATA_CONFLICT',
                        'message' => I18n::translate('دادهٔ ارسالی با وضعیت فعلی سامانه تداخل دارد. لطفاً دوباره تلاش کنید.', 'DATA_CONFLICT'),
                        'details' => [],
                    ],
                ], 409);
            }
            if (str_starts_with($sqlState, '08')) {
                return response()->json([
                    'ok' => false,
                    'error' => [
                        'code' => 'DATABASE_UNAVAILABLE',
                        'message' => I18n::translate('دیتابیس سامانه در دسترس نیست یا هنوز آماده نشده است. لطفاً چند لحظه بعد دوباره تلاش کنید.', 'DATABASE_UNAVAILABLE'),
                        'details' => [],
                    ],
                ], 503);
            }
            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => 'DATABASE_ERROR',
                    'message' => I18n::translate('خطایی در پردازش دیتابیس رخ داد. لطفاً دوباره تلاش کنید.', 'DATABASE_ERROR'),
                    'details' => [],
                ],
            ], 500);
        });
        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => 'HTTP_404',
                    'message' => I18n::translate('صفحه یا منبع مورد نظر یافت نشد.'),
                    'details' => [],
                ],
            ], 404);
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => 'HTTP_404',
                    'message' => I18n::translate('صفحه یا منبع مورد نظر یافت نشد.'),
                    'details' => [],
                ],
            ], 404);
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $status = $e->getStatusCode();
            $message = $e->getMessage() !== '' ? $e->getMessage() : 'درخواست نامعتبر است.';
            if ($status === 404) {
                $message = I18n::translate('صفحه یا منبع مورد نظر یافت نشد.');
            }
            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => "HTTP_{$status}",
                    'message' => I18n::translate($message),
                    'details' => [],
                ],
            ], $status);
        });
        $exceptions->render(function (Throwable $e, Request $request) {
            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => 'INTERNAL_SERVER_ERROR',
                    'message' => I18n::translate('خطای داخلی سرور رخ داده است. لطفاً بعداً تلاش کنید.', 'INTERNAL_SERVER_ERROR'),
                    'details' => [],
                ],
            ], 500);
        });
    })->create();
