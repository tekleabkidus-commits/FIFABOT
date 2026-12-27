<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Broadcast;
use App\Models\User;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;

/** One search box for screens, people and campaigns. */
final class WorkspaceSearch implements GlobalSearchProvider
{
    private const LIMIT = 6;

    public function getResults(string $query): ?GlobalSearchResults
    {
        $query = trim($query);
        $results = GlobalSearchResults::make();

        foreach ([
            'Go to' => $this->screens($query),
            'People' => UserResource::canAccess() ? $this->people($query) : [],
            'Campaigns' => BroadcastResource::canAccess() ? $this->campaigns($query) : [],
        ] as $category => $found) {
            if ($found !== []) {
                $results->category($category, $found);
            }
        }

        return $results;
    }

    /** @return list<GlobalSearchResult> */
    private function screens(string $query): array
    {
        $found = [];

        foreach (Workspace::sections() as $section) {
            foreach ($section['tabs'] as $tab) {
                if (mb_stripos($section['label'].' '.$tab['label'], $query) !== false) {
                    $found[] = new GlobalSearchResult(
                        $section['label'] === $tab['label'] ? $tab['label'] : $section['label'].' › '.$tab['label'],
                        $tab['url'],
                    );
                }
            }
        }

        return array_slice($found, 0, self::LIMIT);
    }

    /** @return list<GlobalSearchResult> */
    private function people(string $query): array
    {
        return User::query()->matching($query)->orderByDesc('last_active_at')->limit(self::LIMIT)->get()
            ->map(fn (User $user): GlobalSearchResult => new GlobalSearchResult(
                $user->first_name ?: 'Unnamed member',
                UserResource::getUrl('view', ['record' => $user]),
                ['Telegram' => $user->username ? '@'.$user->username : (string) $user->tg_chat_id],
            ))->all();
    }

    /** @return list<GlobalSearchResult> */
    private function campaigns(string $query): array
    {
        return Broadcast::query()->where('name', 'ilike', '%'.addcslashes($query, '%_\\').'%')->latest()->limit(self::LIMIT)->get()
            ->map(fn (Broadcast $campaign): GlobalSearchResult => new GlobalSearchResult(
                $campaign->displayName(),
                BroadcastResource::canEdit($campaign)
                    ? BroadcastResource::getUrl('edit', ['record' => $campaign])
                    : BroadcastResource::getUrl('index', ['search' => $campaign->name]),
                ['Status' => $campaign->status->label()],
            ))->all();
    }
}
