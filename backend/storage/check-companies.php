foreach (['acme-group', 'manjushree'] as $tid) {
    tenancy()->initialize(App\Models\Tenant::find($tid));
    echo '== '.$tid.' =='.PHP_EOL;
    App\Models\Company::query()->orderBy('id')->get(['id', 'name', 'is_active', 'created_at'])
        ->each(function ($c) {
            echo '#'.$c->id.' '.$c->name.' active='.(int) $c->is_active.' created='.$c->created_at.PHP_EOL;
        });
    tenancy()->end();
}
