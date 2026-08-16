<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use Illuminate\Routing\Controller;

class ViewController extends Controller
{
    public function categoryIndex() { return view('cmspro.aiproxy::Admin.category.index'); }
    public function categoryForm() { return view('cmspro.aiproxy::Admin.category.form'); }
    public function channelIndex() { return view('cmspro.aiproxy::Admin.channel.index'); }
    public function channelForm() { return view('cmspro.aiproxy::Admin.channel.form'); }
    public function mappingIndex() { return view('cmspro.aiproxy::Admin.mapping.index'); }
    public function mappingForm() { return view('cmspro.aiproxy::Admin.mapping.form'); }
    public function logIndex() { return view('cmspro.aiproxy::Admin.log.index'); }
    public function dashboardIndex() { return view('cmspro.aiproxy::Admin.dashboard'); }
    public function statsIndex() { return view('cmspro.aiproxy::Admin.stats.index'); }
    public function quotaIndex() { return view('cmspro.aiproxy::Admin.quota.index'); }
    public function quotaForm() { return view('cmspro.aiproxy::Admin.quota.form'); }
    public function apiKeyIndex() { return view('cmspro.aiproxy::Admin.apikey.index'); }
    public function apiKeyForm() { return view('cmspro.aiproxy::Admin.apikey.form'); }
    public function settingsIndex() { return view('cmspro.aiproxy::Admin.settings.index'); }
    public function testIndex() { return view('cmspro.aiproxy::Admin.test.index'); }
    public function groupIndex() { return view('cmspro.aiproxy::Admin.group.index'); }
    public function groupForm() { return view('cmspro.aiproxy::Admin.group.form'); }
    public function categoryGroupIndex() { return view('cmspro.aiproxy::Admin.category_group.index'); }
    public function categoryGroupForm() { return view('cmspro.aiproxy::Admin.category_group.form'); }
    public function userKeyIndex() { return view('cmspro.aiproxy::Admin.user-key.index'); }
}
