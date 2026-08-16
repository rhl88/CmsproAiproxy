<?php

namespace App\Apps\CmsproAiproxy;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path('app/Apps/CmsproAiproxy/Config/aiproxy.php'),
            'apps.cmspro.aiproxy'
        );
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
        $this->registerSchedules();
    }

    /**
     * 注册定时任务
     *
     * 渠道恢复与健康检查合并为单一任务（两者均为幂等恢复，查询条件 status=0，
     * 重复执行无害；拆分双任务会在同一周期内对同一渠道做两次连通性测试）；
     * withoutOverlapping 防止上一轮未跑完时下一轮重入（连通性测试耗时较长时可能发生）
     */
    protected function registerSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);

            // 渠道恢复 + 健康检查 - 每5分钟（单任务，防重入）
            $schedule->call(function () {
                try {
                    $count = app(\App\Apps\CmsproAiproxy\Services\CircuitBreakerService::class)
                        ->recoverChannels();
                    if ($count > 0) {
                        \Illuminate\Support\Facades\Log::info('AI代理熔断恢复', ['recovered' => $count]);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('AI代理熔断恢复失败', ['error' => $e->getMessage()]);
                }

                try {
                    $count = app(\App\Apps\CmsproAiproxy\Services\HealthCheckService::class)
                        ->checkDisabledChannels();
                    if ($count > 0) {
                        \Illuminate\Support\Facades\Log::info('AI代理健康检查', ['recovered' => $count]);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('AI代理健康检查失败', ['error' => $e->getMessage()]);
                }
            })->name('aiproxy_channel_recover')->everyFiveMinutes()->withoutOverlapping(10);

            // 渠道动态优先级 - 每小时（开关控制：按近1小时成功率/耗时围绕手工基线调整，防重入）
            $schedule->call(function () {
                try {
                    $result = app(\App\Apps\CmsproAiproxy\Services\AutoPriorityService::class)->adjustAll();
                    if ($result['adjusted'] > 0) {
                        \Illuminate\Support\Facades\Log::info('AI代理动态优先级调整', $result);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('AI代理动态优先级调整失败', ['error' => $e->getMessage()]);
                }
            })->name('aiproxy_auto_priority')->hourly()->withoutOverlapping(10);

            // 过期调用日志清理 - 每天 03:00（按 log_retention_days 配置保留，防重入）
            $schedule->call(function () {
                try {
                    $days = 30;
                    try {
                        $configured = (int) (\App\Models\ConfigItem::where('code', 'app_cmspro_aiproxy_log_retention_days')->value('value') ?? 30);
                        if ($configured > 0) {
                            $days = $configured;
                        }
                    } catch (\Throwable $e) {
                        // 配置读取失败按默认 30 天
                    }

                    $cutoff = now()->subDays($days);
                    $deleted = 0;

                    // chunkById 分批删除，避免大事务锁表与内存溢出
                    \App\Apps\CmsproAiproxy\Models\Log::where('create_time', '<=', $cutoff)
                        ->select('id')
                        ->chunkById(1000, function ($chunk) use (&$deleted) {
                            $deleted += \App\Apps\CmsproAiproxy\Models\Log::whereIn('id', $chunk->pluck('id'))->delete();
                        });

                    if ($deleted > 0) {
                        \Illuminate\Support\Facades\Log::info('AI代理日志清理', ['deleted' => $deleted, 'retention_days' => $days]);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('AI代理日志清理失败', ['error' => $e->getMessage()]);
                }
            })->name('aiproxy_log_cleanup')->dailyAt('03:00')->withoutOverlapping(30);
        });
    }

    protected function registerRoutes(): void
    {
        // 后台页面路由
        Route::prefix('admin/cmspro/aiproxy')
            ->namespace('App\Apps\CmsproAiproxy\Controllers\Admin')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproAiproxy/Routes/admin.php'));

        // 后台API路由
        Route::prefix('admin/cmspro/aiproxy')
            ->namespace('App\Apps\CmsproAiproxy\Controllers\Admin')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproAiproxy/Routes/admin_api.php'));

        // 代理API路由（对外，仅需API密钥验证；应用级限流中间件防刷并保证 429 语义）
        Route::namespace('App\Apps\CmsproAiproxy\Controllers\Proxy')
            ->middleware(['api', \App\Apps\CmsproAiproxy\Middleware\RequestRateLimit::class])
            ->group(base_path('app/Apps/CmsproAiproxy/Routes/proxy.php'));

        // 用户端页面路由
        Route::prefix('user/cmspro/aiproxy')
            ->namespace('App\Apps\CmsproAiproxy\Controllers\User')
            ->middleware(['web', 'auth:web'])
            ->group(base_path('app/Apps/CmsproAiproxy/Routes/user.php'));

        // 用户端API路由
        Route::prefix('api/user/cmspro/aiproxy')
            ->namespace('App\Apps\CmsproAiproxy\Controllers\User')
            ->middleware(['web', 'auth:web'])
            ->group(base_path('app/Apps/CmsproAiproxy/Routes/user_api.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproAiproxy/Views'),
            'cmspro.aiproxy'
        );
    }
}
