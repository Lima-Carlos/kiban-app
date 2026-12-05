<?php

namespace App\Modules\Caixa\Filament\Receivables\Pages;

use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListReceivables extends ListRecords
{
    protected static string $resource = ReceivableResource::class;

    /** Says why a new charge cannot be made (read-only, no permission). */
    public function getSubheading(): string|Htmlable|null
    {
        $response = ReceivableResource::getCreateAuthorizationResponse();

        return $response->denied() ? $response->message() : null;
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
