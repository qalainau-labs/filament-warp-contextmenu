<?php

namespace Qalainau\FilamentWarpContextMenu\Tests\Fixtures;

use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\Resources\CustomerResource;

class EditFieldPage extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    public function form(Schema $schema): Schema
    {
        return app(FieldPage::class)->form($schema);
    }
}
