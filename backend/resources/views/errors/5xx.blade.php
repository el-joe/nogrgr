{{-- Rendered by App\Shared\Http\ErrorPages (panel / central / store theme / static page, decision #201). --}}
{!! \App\Shared\Http\ErrorPages::html($exception ?? null, isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500) !!}
