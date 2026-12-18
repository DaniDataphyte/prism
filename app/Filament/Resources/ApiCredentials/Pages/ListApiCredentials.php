<?php

namespace App\Filament\Resources\ApiCredentials\Pages;

use App\Filament\Resources\ApiCredentials\ApiCredentialResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListApiCredentials extends ListRecords
{
    protected static string $resource = ApiCredentialResource::class;

    public function getSubheading(): ?string
    {
        return 'Issue or revoke access to approved data from '.Filament::getTenant()->name.'.';
    }
}
