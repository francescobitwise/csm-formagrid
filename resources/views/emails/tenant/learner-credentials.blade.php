<x-mail::message>
# Le tue credenziali di accesso

Ciao **{{ $userName }}**,

@if($newlyCreated ?? true)
è stato creato un account **{{ $appName }}**@if($tenantId) per l’organizzazione **{{ $tenantId }}**@endif. Usa i dati qui sotto per accedere (dopo il login puoi cambiare la password da «Account»).
@else
la password del tuo account **{{ $appName }}**@if($tenantId) per l’organizzazione **{{ $tenantId }}**@endif è stata aggiornata. Usa i dati qui sotto per accedere.
@endif

<x-mail::panel>
**URL:** [{{ $loginUrl }}]({{ $loginUrl }})<br>
**Email:** {{ $email }}<br>
**Password{{ ($newlyCreated ?? true) ? ' temporanea' : '' }}:** `{{ $plainPassword }}`
</x-mail::panel>

<x-mail::button :url="$loginUrl">
Accedi ora
</x-mail::button>

Per sicurezza, non inoltrare questa email e non condividere la password.

{{ $appName }}
</x-mail::message>
