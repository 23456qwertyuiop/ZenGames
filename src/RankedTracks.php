<?php
declare(strict_types=1);

final class RankedTracks
{
    public static function listTracks(): array
    {
        return [
            'sky_dash' => [
                'id' => 'sky_dash',
                'name' => '云端竞速赛',
                'color' => '#1873d3',
                'goalZ' => -112.0,
                'startZ' => 0.0,
            ],
            'spin_gauntlet' => [
                'id' => 'spin_gauntlet',
                'name' => '旋风障碍赛',
                'color' => '#e08e00',
                'goalZ' => -114.0,
                'startZ' => 0.0,
            ],
            'star_circuit' => [
                'id' => 'star_circuit',
                'name' => '星环冲刺赛',
                'color' => '#6750a4',
                'goalZ' => -116.0,
                'startZ' => 0.0,
            ],
        ];
    }

    public static function pickRandomTrackId(): string
    {
        $ids = array_keys(self::listTracks());
        return $ids[random_int(0, count($ids) - 1)];
    }

    public static function buildScene(string $trackId): array
    {
        return match ($trackId) {
            'spin_gauntlet' => self::spinGauntlet(),
            'star_circuit' => self::starCircuit(),
            default => self::skyDash(),
        };
    }

    private static function baseConfig(string $sky, string $trackId, float $goalZ): array
    {
        return [
            'version' => 3,
            'mode' => '3d',
            'isRanked' => true,
            'trackId' => $trackId,
            'goalZ' => $goalZ,
            'startZ' => 0,
            'multiplayer' => ['enabled' => true, 'enableChat' => false, 'maxPlayers' => 5],
            'world' => [
                'skyColor' => $sky,
                'fogColor' => $sky,
                'fogDensity' => 0.0042,
                'ambientColor' => '#eef6ff',
                'ambientIntensity' => 0.92,
                'sunColor' => '#fff9ed',
                'sunIntensity' => 1.22,
                'gravity' => -24,
                'fallResetY' => -14,
            ],
            'camera' => [
                'mode' => 'third_person',
                'allowSwitch' => true,
                'distance' => 9.8,
                'height' => 4.6,
                'fov' => 62,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 9.4,
                'jumpForce' => 11.8,
                'rollBoost' => 16.5,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'triggers' => [],
            'script' => '',
        ];
    }

    private static function skyDash(): array
    {
        $scene = self::baseConfig('#c9e4ff', 'sky_dash', -112.0);
        $scene['objects'] = [
            // 起跑宽台（容纳 5 人并排起跑）
            ['id' => 'start_pad', 'name' => '起跑区', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 10], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'gate_l', 'name' => '发令柱左', 'type' => 'cylinder', 'position' => [-6.2, 2.8, -4.5], 'rotation' => [0, 0, 0], 'scale' => [0.7, 4.6, 0.7], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'gate_r', 'name' => '发令柱右', 'type' => 'cylinder', 'position' => [6.2, 2.8, -4.5], 'rotation' => [0, 0, 0], 'scale' => [0.7, 4.6, 0.7], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'gate_top', 'name' => '发令横梁', 'type' => 'box', 'position' => [0, 5.2, -4.5], 'rotation' => [0, 0, 0], 'scale' => [13.4, 0.8, 0.9], 'color' => '#f5b301', 'collider' => false],
            // 第1段：加速直道 + 糖果柱阵
            ['id' => 'lane_1', 'name' => '加速冲刺道', 'type' => 'box', 'position' => [0, 0, -16], 'rotation' => [0, 0, 0], 'scale' => [12, 1.0, 22], 'color' => '#e3eefb', 'collider' => true],
            ['id' => 'boost_1', 'name' => '加速带 1', 'type' => 'boost', 'position' => [0, 0.56, -11], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.16, 4.2], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 17]],
            ['id' => 'bump_1', 'name' => '弹力柱 A', 'type' => 'bumper', 'position' => [-3.2, 1.4, -18], 'rotation' => [0, 0, 0], 'scale' => [1.8, 1.8, 1.8], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'bump_2', 'name' => '弹力柱 B', 'type' => 'bumper', 'position' => [3.2, 1.4, -18], 'rotation' => [0, 0, 0], 'scale' => [1.8, 1.8, 1.8], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'bump_3', 'name' => '弹力柱 C', 'type' => 'bumper', 'position' => [0, 1.4, -23], 'rotation' => [0, 0, 0], 'scale' => [2.0, 1.8, 2.0], 'color' => '#f5b301', 'collider' => true, 'props' => ['knockback' => 14]],
            // 第2段：双旋转横杆广场
            ['id' => 'arena_1', 'name' => '旋杆赛台', 'type' => 'box', 'position' => [0, 0.3, -38], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 18], 'color' => '#d2e6fc', 'collider' => true],
            ['id' => 'spin_1', 'name' => '旋转横杆 1', 'type' => 'spinner', 'position' => [0, 1.65, -35], 'rotation' => [0, 0, 0], 'scale' => [11.5, 0.65, 0.65], 'color' => '#f5b301', 'collider' => false, 'props' => ['speed' => 1.75, 'knockback' => 15]],
            ['id' => 'spin_2', 'name' => '旋转横杆 2', 'type' => 'spinner', 'position' => [0, 1.65, -42], 'rotation' => [0, 1.5, 0], 'scale' => [11.5, 0.65, 0.65], 'color' => '#e04f3e', 'collider' => false, 'props' => ['speed' => -1.9, 'knockback' => 15]],
            // 中段检查点
            ['id' => 'cp_mid', 'name' => '中段检查台', 'type' => 'checkpoint', 'position' => [0, 0.6, -52], 'rotation' => [0, 0, 0], 'scale' => [12, 1.0, 6.5], 'color' => '#0f7661', 'collider' => true],
            // 第3段：三路浮桥（中路快但窄，两侧稳但动）
            ['id' => 'bridge_c', 'name' => '中路高速窄桥', 'type' => 'box', 'position' => [0, 0.8, -66], 'rotation' => [0, 0, 0], 'scale' => [2.8, 0.8, 20], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'boost_mid', 'name' => '中路加速带', 'type' => 'boost', 'position' => [0, 1.28, -64], 'rotation' => [0, 0, 0], 'scale' => [2.4, 0.16, 4.5], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'bridge_l', 'name' => '左路移动浮台', 'type' => 'moving', 'position' => [-5.4, 0.8, -61], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.8, 7.5], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'z', 'range' => 3.6, 'speed' => 1.5]],
            ['id' => 'bridge_r', 'name' => '右路移动浮台', 'type' => 'moving', 'position' => [5.4, 0.8, -70], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.8, 7.5], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'z', 'range' => 3.6, 'speed' => -1.5]],
            // 第4段：弹跳菇跃升台
            ['id' => 'pad_pre', 'name' => '跃升起跳台', 'type' => 'checkpoint', 'position' => [0, 1.0, -81], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 8], 'color' => '#2b86e6', 'collider' => true],
            ['id' => 'bounce_l', 'name' => '弹跳菇左', 'type' => 'bounce', 'position' => [-3.8, 1.7, -84.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
            ['id' => 'bounce_c', 'name' => '弹跳菇中', 'type' => 'bounce', 'position' => [0, 1.7, -84.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
            ['id' => 'bounce_r', 'name' => '弹跳菇右', 'type' => 'bounce', 'position' => [3.8, 1.7, -84.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
            // 终段冲刺坡与巅峰冲线拱门
            ['id' => 'final_deck', 'name' => '巅峰冲刺大道', 'type' => 'box', 'position' => [0, 6.2, -102], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 24], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'boost_fin', 'name' => '冲线加速带', 'type' => 'boost', 'position' => [0, 6.88, -98], 'rotation' => [0, 0, 0], 'scale' => [7.0, 0.16, 4.8], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'fin_l', 'name' => '终点柱左', 'type' => 'cylinder', 'position' => [-5.5, 9.5, -112], 'rotation' => [0, 0, 0], 'scale' => [0.9, 5.4, 0.9], 'color' => '#f5b301', 'collider' => true],
            ['id' => 'fin_r', 'name' => '终点柱右', 'type' => 'cylinder', 'position' => [5.5, 9.5, -112], 'rotation' => [0, 0, 0], 'scale' => [0.9, 5.4, 0.9], 'color' => '#f5b301', 'collider' => true],
            ['id' => 'fin_top', 'name' => '巅峰冠门', 'type' => 'box', 'position' => [0, 12.2, -112], 'rotation' => [0, 0, 0], 'scale' => [12.4, 1.0, 1.0], 'color' => '#1873d3', 'collider' => false],
            ['id' => 'goal_ranked', 'name' => '巅峰终点线', 'type' => 'goal', 'position' => [0, 8.6, -112], 'rotation' => [0, 0, 0], 'scale' => [10.4, 3.8, 1.4], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 0]],
        ];
        return $scene;
    }

    private static function spinGauntlet(): array
    {
        $scene = self::baseConfig('#ffe9c9', 'spin_gauntlet', -114.0);
        $scene['objects'] = [
            ['id' => 'start_pad', 'name' => '起跑区', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 10], 'color' => '#fff9ef', 'collider' => true],
            ['id' => 'sg_1', 'name' => '旋风大舞台 1', 'type' => 'box', 'position' => [0, 0, -19], 'rotation' => [0, 0, 0], 'scale' => [14, 1.0, 26], 'color' => '#ffdfa8', 'collider' => true],
            ['id' => 'sp_a', 'name' => '大旋风 1', 'type' => 'spinner', 'position' => [0, 1.35, -13], 'rotation' => [0, 0, 0], 'scale' => [12.5, 0.65, 0.7], 'color' => '#b84a27', 'collider' => false, 'props' => ['speed' => 1.9, 'knockback' => 16]],
            ['id' => 'sp_b', 'name' => '大旋风 2', 'type' => 'spinner', 'position' => [0, 1.35, -24], 'rotation' => [0, 1.2, 0], 'scale' => [12.5, 0.65, 0.7], 'color' => '#1873d3', 'collider' => false, 'props' => ['speed' => -2.1, 'knockback' => 16]],
            ['id' => 'cp_1', 'name' => '检查台 1', 'type' => 'checkpoint', 'position' => [0, 0.4, -37], 'rotation' => [0, 0, 0], 'scale' => [12, 1.0, 8], 'color' => '#0f7661', 'collider' => true],
            // 交替横移踏板阵
            ['id' => 'mv_1', 'name' => '摆动桥 1', 'type' => 'moving', 'position' => [0, 0.8, -48], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 5.6], 'color' => '#e08e00', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.2, 'speed' => 1.6]],
            ['id' => 'mv_2', 'name' => '摆动桥 2', 'type' => 'moving', 'position' => [0, 1.2, -57], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 5.6], 'color' => '#b84a27', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.2, 'speed' => -1.7]],
            ['id' => 'mv_3', 'name' => '摆动桥 3', 'type' => 'moving', 'position' => [0, 1.6, -66], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 5.6], 'color' => '#e08e00', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.2, 'speed' => 1.8]],
            ['id' => 'cp_2', 'name' => '检查台 2', 'type' => 'checkpoint', 'position' => [0, 1.8, -76], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 9], 'color' => '#0f7661', 'collider' => true],
            // 弹球走廊 + 终点
            ['id' => 'sg_fin', 'name' => '终极弹球道', 'type' => 'box', 'position' => [0, 1.8, -98], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 34], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'bp_1', 'name' => '弹力鼓 1', 'type' => 'bumper', 'position' => [-3.4, 3.1, -88], 'rotation' => [0, 0, 0], 'scale' => [2.2, 2.0, 2.2], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 15]],
            ['id' => 'bp_2', 'name' => '弹力鼓 2', 'type' => 'bumper', 'position' => [3.4, 3.1, -88], 'rotation' => [0, 0, 0], 'scale' => [2.2, 2.0, 2.2], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 15]],
            ['id' => 'sp_fin', 'name' => '终段高速杆', 'type' => 'spinner', 'position' => [0, 3.1, -99], 'rotation' => [0, 0, 0], 'scale' => [12.0, 0.65, 0.65], 'color' => '#e04f3e', 'collider' => false, 'props' => ['speed' => 2.2, 'knockback' => 16]],
            ['id' => 'boost_sg', 'name' => '冲线加速带', 'type' => 'boost', 'position' => [0, 2.38, -106], 'rotation' => [0, 0, 0], 'scale' => [6.5, 0.16, 4.5], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'goal_ranked', 'name' => '巅峰终点线', 'type' => 'goal', 'position' => [0, 4.2, -114], 'rotation' => [0, 0, 0], 'scale' => [10.4, 3.8, 1.4], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 0]],
        ];
        return $scene;
    }

    private static function starCircuit(): array
    {
        $scene = self::baseConfig('#dfd6ff', 'star_circuit', -116.0);
        $scene['objects'] = [
            ['id' => 'start_pad', 'name' => '星环起点', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 10], 'color' => '#f6f2ff', 'collider' => true],
            ['id' => 'st_1', 'name' => '星轨直道', 'type' => 'box', 'position' => [0, 0, -18], 'rotation' => [0, 0, 0], 'scale' => [11, 1.0, 24], 'color' => '#e5dcfa', 'collider' => true],
            ['id' => 'boost_s1', 'name' => '光速带 1', 'type' => 'boost', 'position' => [0, 0.56, -12], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.16, 5.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'haz_s1', 'name' => '脉冲激光 1', 'type' => 'hazard', 'position' => [0, 0.78, -22], 'rotation' => [0, 0, 0], 'scale' => [10.6, 0.45, 1.1], 'color' => '#d93829', 'collider' => false],
            ['id' => 'b_s1', 'name' => '星云弹跳台', 'type' => 'bounce', 'position' => [0, 0.8, -33], 'rotation' => [0, 0, 0], 'scale' => [8.0, 0.6, 4.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 17.5]],
            ['id' => 'cp_s1', 'name' => '星环高台', 'type' => 'checkpoint', 'position' => [0, 5.2, -48], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 14], 'color' => '#6750a4', 'collider' => true],
            ['id' => 'spin_s1', 'name' => '星环扫杆', 'type' => 'spinner', 'position' => [0, 6.5, -48], 'rotation' => [0, 0, 0], 'scale' => [11.6, 0.65, 0.65], 'color' => '#f5b301', 'collider' => false, 'props' => ['speed' => 1.85, 'knockback' => 15]],
            // 阶梯飞跃
            ['id' => 'step_l', 'name' => '左星岛', 'type' => 'box', 'position' => [-4.2, 5.2, -62], 'rotation' => [0, 0, 0], 'scale' => [5.0, 0.9, 6.5], 'color' => '#7c5cbf', 'collider' => true],
            ['id' => 'step_r', 'name' => '右星岛', 'type' => 'box', 'position' => [4.2, 5.2, -62], 'rotation' => [0, 0, 0], 'scale' => [5.0, 0.9, 6.5], 'color' => '#7c5cbf', 'collider' => true],
            ['id' => 'mov_s1', 'name' => '星际摆渡', 'type' => 'moving', 'position' => [0, 5.4, -73], 'rotation' => [0, 0, 0], 'scale' => [6.5, 0.8, 6.5], 'color' => '#1873d3', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 3.5, 'speed' => 1.5]],
            ['id' => 'cp_s2', 'name' => '终盘检查点', 'type' => 'checkpoint', 'position' => [0, 5.6, -85], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 9], 'color' => '#0f7661', 'collider' => true],
            ['id' => 'fin_s', 'name' => '巅峰星环大道', 'type' => 'box', 'position' => [0, 5.6, -104], 'rotation' => [0, 0, 0], 'scale' => [13, 1.2, 28], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'boost_s2', 'name' => '终极光速带', 'type' => 'boost', 'position' => [0, 6.28, -96], 'rotation' => [0, 0, 0], 'scale' => [6.6, 0.16, 5.2], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 19]],
            ['id' => 'bp_s1', 'name' => '星核弹柱左', 'type' => 'bumper', 'position' => [-3.0, 7.0, -104], 'rotation' => [0, 0, 0], 'scale' => [2.0, 2.0, 2.0], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'bp_s2', 'name' => '星核弹柱右', 'type' => 'bumper', 'position' => [3.0, 7.0, -104], 'rotation' => [0, 0, 0], 'scale' => [2.0, 2.0, 2.0], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'goal_ranked', 'name' => '星环终点门', 'type' => 'goal', 'position' => [0, 8.0, -116], 'rotation' => [0, 0, 0], 'scale' => [10.4, 3.8, 1.4], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 0]],
        ];
        return $scene;
    }
}
