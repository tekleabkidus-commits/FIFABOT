<x-filament-panels::page>
    <div class="kb-profile">
        <x-kb.card flush>@include('filament.partials.person-details', ['user' => $user])</x-kb.card>
        <x-kb.card flush class="kb-profile-chat">@include('filament.partials.conversation-thread', ['user' => $user])</x-kb.card>
    </div>
</x-filament-panels::page>
