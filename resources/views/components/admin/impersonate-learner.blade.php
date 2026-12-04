@props(['user' => null, 'iconOnly' => false])

@tenantcan('learners.manage')
    @if ($user && $user->isLearner())
        <form method="post" action="{{ route('tenant.admin.learners.impersonate', $user) }}" class="inline">
            @csrf
            <button type="submit"
                    title="Entra come allievo"
                    aria-label="Entra come allievo"
                    {{ $attributes->merge(['class' => $iconOnly ? 'btn btn-ghost btn-sm btn-square' : 'btn btn-ghost btn-xs inline-flex items-center gap-1']) }}
                    onclick="return confirm(@js('Entrare come '.$user->displayName().'? Vedrai i suoi corsi. I progressi registrati da qui sono i suoi.'))">
                <i @class(['ph ph-sign-in', 'text-lg' => $iconOnly, 'text-sm' => ! $iconOnly])></i>
                @unless ($iconOnly)
                    Entra come allievo
                @endunless
            </button>
        </form>
    @endif
@endtenantcan
