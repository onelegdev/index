{{-- Semantic component: the markup comes from the kit, which draws the entries read from the slot's nested list. --}}
@php $entries ??= \Onelegdev\Index\Kits\FileTree::parse((string) $slot); @endphp
@include(app(\Onelegdev\Index\Kits\KitResolver::class)->view('file-tree'))
