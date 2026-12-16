{{-- Accordions are part of Flux Pro; without it, the default kit's disclosure is used. --}}
@include(\Onelegdev\Index\Kits\KitResolver::fluxProView('details') ?? 'index::kits.default.details')
