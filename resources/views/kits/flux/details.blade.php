{{-- Accordions are part of Flux Pro; without it, the default kit's disclosure is used. --}}
@include(\Onelegdev\Rubric\Kits\KitResolver::fluxProView('details') ?? 'rubric::kits.default.details')
