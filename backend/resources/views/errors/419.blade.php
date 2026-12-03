{{-- Rendered by App\Shared\Http\ErrorPages (panel / central / store theme / static page, decision #204). --}}
{!! \App\Shared\Http\ErrorPages::html($exception ?? null, isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 419) !!}
