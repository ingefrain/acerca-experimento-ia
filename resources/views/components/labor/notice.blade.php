@props(['title'])
<section class="card" aria-label="{{ $title }}"><h2>{{ $title }}</h2>{{ $slot }}</section>
