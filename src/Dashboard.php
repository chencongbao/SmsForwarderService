<?php

namespace Chencongbao\SmsForwarderService;

use Dcat\Admin\Admin;
use Dcat\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Dashboard
{
    private function guard($page)
    {
        abort_unless(isset(Install::PAGES[$page]), 404);
        abort_unless(Admin::user() && Admin::user()->isAdministrator(), 403);
    }

    public function show(Content $content, string $page)
    {
        $this->guard($page);

        if ($page === 'devices' && request()->has('runtime') && request()->expectsJson()) {
            $a = Hub::validate(request()->query(), ['runtime'=>'required|uuid']);
            return response()->json(['html'=>DeviceStatus::render($a['runtime'])])->header('Cache-Control','private, no-store');
        }
        if ($page === 'devices' && request()->has('apps') && request()->expectsJson()) {
            $a = Hub::validate(request()->query(), ['apps'=>'required|uuid']);
            return response()->json(['html'=>DeviceApps::render($a['apps'])])->header('Cache-Control','private, no-store');
        }
        if ($page === 'devices' && request()->has('list_refresh') && request()->expectsJson()) {
            Hub::validate(request()->query(), ['page'=>'required|integer|min:1|max:1000000']);
            return response()->json(DeviceOverview::render(request(), true))
                ->header('Cache-Control', 'private, no-store');
        }
        if ($page === 'devices' && request()->has('presence') && request()->expectsJson()) {
            $params = Hub::validate(request()->query(), ['ids'=>'sometimes|array|max:30', 'ids.*'=>'required|uuid']);
            return response()->json(Presence::snapshot($params['ids'] ?? []))
                ->header('Cache-Control', 'private, no-store');
        }
        if ($page === 'devices' && request()->has('edit') && request()->expectsJson()) {
            return response()->json(['html' => DeviceOverview::render(request())])
                ->header('Cache-Control', 'private, no-store');
        }

        if ($page === 'versions') {
            return response($content->header(Install::PAGES[$page])->body(Versions::render())->render())
                ->header('Cache-Control','private, no-store');
        }
        if ($page === 'enhanced') {
            return redirect(admin_url('sms-forwarder/general').'#sf-enhanced');
        }
        if ($page === 'general') {
            $policy = RuleManager::read();
            $html = view('sfs::'.$page, compact('policy'))->render();
            return response($content->header(Install::PAGES[$page])->body($html)->render())->header('Cache-Control', 'private, no-store');
        }
        if (in_array($page, ['rules', 'channels'], true)) {
            $type = request('type', 'sms');
            if ($type === 'call') $type = 'sms';
            abort_unless(is_string($type) && isset(ForwardRule::FORWARD_TYPES[$type]), 404);
            $policy = RuleManager::read();
            $sources = $policy['sources'][$type] ?? [];
            $appOptions = $page === 'rules' && $type === 'notification'
                ? DeviceApps::notificationOptions($policy['enhanced'] ?? []) : [];
            $receiptDevices = $page === 'rules' && $type === 'sms'
                ? DB::table('sfs_devices')->where('status','active')->where('approval','approved')->orderBy('name')->get(['id','name']) : [];
            $html = view('sfs::rules', compact('receiptDevices', 'policy', 'type', 'sources', 'page', 'appOptions'))->render();

            return response($content->header($page === 'channels' ? '发送通道' : '转发规则')->body($html)->render())->header('Cache-Control', 'private, no-store');
        }

        return response($this->render($content, $page)->render())->header('Cache-Control', 'private, no-store');
    }

    private function render(Content $content, $page)
    {
        if ($page === 'devices') {
            return $content->header(request()->has('device') ? '转发日志' : '设备管理')
                ->body(DeviceOverview::render(request()));
        }

        $settings = DB::table('sfs_settings')->first();
        $url = Hub::url();
        $devices = DB::table('sfs_devices')->where('status','<>','deleted')->select(['id', 'status', 'name', 'last_seen', 'online', 'sims', 'battery', 'network', 'version', 'enabled', 'accepted', 'revision'])->orderByDesc('created_at')->paginate(30);
        $preferences = $page === 'config' ? DB::table('sms_device_policies')->whereIn('device_id', $devices->pluck('id'))->pluck('settings', 'device_id') : collect();
        $rows = match ($page) {
            'sms','notification' => DB::table('sfs_messages')->where('type', $page)->latest('id')->paginate(30),
            'logs' => DB::table('sfs_logs')->latest('id')->paginate(30),
            default => $devices,
        };
        $view = view('sfs::dashboard', compact('settings', 'url', 'devices', 'rows', 'preferences', 'page'))->render();

        return $content->header(Install::PAGES[$page])->body($view);
    }

    public function save(Request $r, Content $content, string $page)
    {
        $this->guard($page);
        abort_unless(hash_equals($r->session()->token(), (string) $r->input('_token')), 419);
        if ($page === 'versions') {
            try {
                Versions::save($r->all(), (int) Admin::user()->getKey());
            } catch (\Illuminate\Validation\ValidationException $e) {
                return redirect()->route('sfs.show',['page'=>$page])->with('sf_version_error',$e->validator->errors()->first())
                    ->with('sf_version_origin',$r->input('origin'))
                    ->with('sf_version_product',is_string($r->input('product')) ? mb_substr($r->input('product'),0,500) : null);
            }
            return redirect()->route('sfs.show',['page'=>$page])->with('sf_version_saved',true);
        }
        if ($page === 'devices' && $r->input('action') === 'apps') {
            DeviceApps::save($r->all(), (int) Admin::user()->getKey());
            return response()->json(['saved'=>true]);
        }
        if (in_array($page, ['rules', 'channels', 'general', 'enhanced'], true)) {
            abort_if($r->input('type') === 'call', 422, '已停止支持通话规则');
            if ($page === 'general') $r->merge(['call'=>false, 'call_types'=>[]]);
            abort_unless(($page === 'general') === ($r->input('action') === 'general'), 422);
            try {
                if ($page === 'enhanced') {
                    abort_unless($r->input('action') === 'enhanced', 422);
                    return response()->json(EnhancedSettings::save($r->all(), (int) Admin::user()->getKey()));
                }
                if ($r->input('action') === 'channel_check') {
                    $request = $r->validate(['id' => 'nullable|uuid']);
                    $policy = RuleManager::read();
                    $old = array_column($policy['channels'] ?? [], null, 'id')[$request['id'] ?? ''] ?? null;
                    ForwardChannel::parse($r->all(), $old);

                    return response()->json(['checked' => true]);
                }
                if ($r->input('type') === 'sms' && in_array($r->input('action'), ['save','test'], true)) {
                    if ($r->input('preset') === null || $r->input('preset') === '') {
                        $r->merge(['preset'=>'none']);
                    }
                }
                if ($r->input('action') === 'test') {
                    $rule = ForwardRule::parse($r->all());
                    $m = $r->validate(['sample.source' => 'nullable|string|max:160', 'sample.content' => 'nullable|string|max:8192',
                        'sample.uid' => 'nullable|integer|min:0', 'sample.title' => 'nullable|string|max:256', 'sample.call_type' => 'nullable|string|max:32',
                        'sample.slot' => 'required|integer|between:-1,1', 'sample.time' => 'nullable|date_format:Y-m-d\TH:i',
                    ])['sample'];
                    $policy = RuleManager::read();
                    $zone = $policy['zone'] ?? config('app.timezone');
                    $m['type'] = $rule['type'];
                    $m['slot'] = (int) $m['slot'];
                    $m['received_at'] = (new \DateTimeImmutable(($m['time'] ?? null) ?: 'now', new \DateTimeZone($zone)))->getTimestamp();
                    if ($rule['type'] !== 'call' && $r->exists('sources')) {
                        $r->validate(['sources' => 'nullable|string|max:8200']);
                        $groups = RuleManager::withSources($policy['sources'] ?? [], $rule['type'], $r->input('sources'));
                        if (!in_array($m['source'] ?? '', $groups[$rule['type']], true)) {
                            return response()->json(['matched'=>false, 'output'=>'', 'reason'=>'模拟来源不在当前清单中']);
                        }
                    }
                    $match = ForwardRule::matches($rule, $m, $zone);

                    return response()->json(['matched' => $match, 'output' => $match ? ForwardRule::render($rule, $m, $zone) : '']);
                }

                return response()->json(RuleManager::save($r->all(), (int) Admin::user()->getKey()));
            } catch (\Illuminate\Validation\ValidationException $e) {
                return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
            }
        }
        if ($page === 'config' && $r->input('action') === 'preferences') {
            $a = $r->validate(['id' => 'required|uuid', 'revision' => 'required|integer|min:1',
                'retries' => 'required|integer|between:0,10']);
            DevicePolicy::update($a['id'], (int) $a['revision'], ['heartbeat_minutes' => 1, 'retries' => (int) $a['retries']], (int) Admin::user()->getKey());

            return redirect()->route('sfs.show', ['page' => 'config']);
        }
        $actor = 'admin:'.Admin::user()->getKey();
        if ($page === 'settings') {
            $url = strtolower(rtrim(trim((string) $r->input('url')), '/'));
            $url = preg_replace('/:443$/', '', $url);
            abort_unless(filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https://[a-z0-9.-]+(:[0-9]{1,5})?$~iD', $url), 422, '请填写 HTTPS 域名，不含路径');
            DB::table('sfs_settings')->where('id', 1)->update(['url' => $url, 'registration' => $r->boolean('registration')]);
            Hub::audit('settings', null, $actor);
        } else {
            self::change($page, $r->only('id', 'action', 'code', 'sms', 'notification', 'enabled', 'name', 'slots', 'stamp'), $actor);
        }

        if ($page === 'devices' && $r->input('action') === 'edit' && $r->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect()->route('sfs.show', ['page' => $page]);
    }

    public static function change(string $page, array $a, string $actor): void
    {
        DB::transaction(function () use ($page, $a, $actor) {
            $q = DB::table('sfs_devices')->where('id', $a['id'] ?? '');
            if ($page === 'devices' && ($a['action'] ?? '') === 'delete_device') {
                // Lock in the same order as device registration.
                $fp = (clone $q)->value('fingerprint');
                if ($fp !== null) {
                    DB::table('sfs_installations')->where('fingerprint', $fp)->lockForUpdate()->first();
                }
            }
            $d = (clone $q)->lockForUpdate()->first();
            abort_unless($d && $d->status !== 'deleted' && ($d->status !== 'revoked' || ($a['action'] ?? '') === 'delete_device'), 404);
            $action = $a['action'] ?? '';
            if ($page === 'devices' && $action === 'delete_device') {
                abort_unless((string)$d->revision === (string)($a['stamp'] ?? ''), 409);
                foreach (['sfs_rules', 'sms_device_policies', 'sfs_device_apps', 'sfs_nonces',
                    'sfs_messages', 'sfs_diagnostics', 'sfs_run_logs', 'sfs_logs'] as $table) {
                    DB::table($table)->where('device_id', $d->id)->delete();
                }
                $q->delete();
                if ($d->fingerprint !== null) {
                    $installation = DB::table('sfs_installations')->where('fingerprint', $d->fingerprint);
                    if (!DB::table('sfs_devices')->where('fingerprint', $d->fingerprint)->lockForUpdate()->first()) {
                        $installation->delete();
                    }
                }
                return; // Skip the common audit write after deleting the device.
            } elseif ($page === 'devices' && in_array($action, ['authorize','disable'], true)) {
                abort_unless($d->status === 'active' && (string)$d->revision === (string)($a['stamp'] ?? ''), 409);
                $q->update(['enabled'=>$action === 'authorize', 'approval'=>$action === 'authorize' ? 'approved' : 'disabled',
                    'revision'=>$d->revision + 1, 'accepted'=>0, 'updated_at'=>now()]);
            } elseif ($page === 'devices' && $action === 'edit') {
                abort_unless($d->status === 'active', 403);
                $q->update(DeviceProfile::edit($d, $a) + ['updated_at' => now()]);
            } elseif ($page === 'devices' && $action === 'revoke') {
                $q->update(['secret' => null, 'status' => 'revoked', 'online' => false, 'enabled' => false, 'updated_at' => now()]);
            } elseif ($page === 'rules' || $page === 'config') {
                abort_unless($d->status === 'active', 403);
                $update = ['revision' => $d->revision + 1, 'accepted' => 0, 'updated_at' => now()];
                if ($page === 'rules') {
                    $list = [];
                    foreach (['sms', 'notification'] as $type) {
                        foreach (array_unique(array_map('trim', preg_split('/\R/', (string) ($a[$type] ?? '')))) as $source) {
                            if ($source === '') {
                                continue;
                            }
                            abort_if(str_contains($source, '*') || mb_strlen($source) > 160 || count($list) >= 50, 422, '每台设备最多 50 个精确来源，不支持通配符');
                            $list[] = ['device_id' => $d->id, 'type' => $type, 'source' => $source];
                        }
                    }
                    DB::table('sfs_rules')->where('device_id', $d->id)->delete();
                    if ($list) {
                        DB::table('sfs_rules')->insert($list);
                    }
                } else {
                    $update['enabled'] = ! empty($a['enabled']);
                    $update['name'] = Hub::validate($a, ['name' => 'required|string|max:80'])['name'];
                }
                $q->update($update);
                $action = $page;
            } else {
                abort(422);
            }
            Hub::audit($action, $d->id, $actor);
        });
    }
}
