{{-- Accordions are part of Flux Pro; without it, the default kit's disclosure is used. --}}
@include(\Onelegdev\Index\Kits\KitResolver::fluxHas('accordion') ? 'index::kits.flux.pro.details' : 'index::kits.default.details')
