{{-- Status pill (Figma State 12:40366): tone() / label() of the request's status enum. --}}
<x-ui::status :status="$request->getAttribute('status')" />
