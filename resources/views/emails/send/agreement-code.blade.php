@component('mail::layout')
    {{-- Header --}}
    @slot('header')
        @component('mail::header', ['url' => ''])
        @if($data['logo'])
            <img class="header-logo" src="{{asset($data['logo'])}}" alt="{{$data['company_name']}}">
        @else
            {{$data['company_name']}}
        @endif
        @endcomponent
    @endslot

    {{-- Body --}}
    @slot('subcopy')
        @component('mail::subcopy')
            {{ $data['body'] }}

            <p style="font-size: 28px; letter-spacing: 6px; font-weight: bold; text-align: center;">{{ $data['code'] }}</p>
        @endcomponent
    @endslot

    {{-- Footer --}}
    @slot('footer')
        @component('mail::footer')
            @include('emails.partials.powered-by')
        @endcomponent
    @endslot
@endcomponent
