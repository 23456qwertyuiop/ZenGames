import 'dart:convert';

// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:webview_flutter/webview_flutter.dart';

const String kZenGamesBaseUrl = String.fromEnvironment(
  'ZENGAMES_BASE_URL',
  defaultValue: 'https://zenlc.cn:760',
);

const String kAppUserAgent = 'Mozilla/5.0 (Mobile; ZenGamesApp/1.1)';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await SystemChrome.setPreferredOrientations(const [
    DeviceOrientation.landscapeLeft,
    DeviceOrientation.landscapeRight,
  ]);
  await SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
  runApp(const ZenGamesApp());
}

class ZenGamesApp extends StatelessWidget {
  const ZenGamesApp({super.key});

  @override
  Widget build(BuildContext context) {
    final scheme = ColorScheme.fromSeed(
      seedColor: const Color(0xFF1873D3),
      surface: const Color(0xFFF3F8FE),
      primary: const Color(0xFF1873D3),
      primaryContainer: const Color(0xFFD2E6FC),
      onPrimaryContainer: const Color(0xFF002E5E),
      brightness: Brightness.light,
    );

    return MaterialApp(
      title: 'ZenGames',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        colorScheme: scheme,
        scaffoldBackgroundColor: const Color(0xFFF3F8FE),
        appBarTheme: const AppBarTheme(
          backgroundColor: Color(0xFFEBF3FC),
          foregroundColor: Color(0xFF141C24),
          elevation: 0,
          scrolledUnderElevation: 0,
          toolbarHeight: 44,
        ),
        cardTheme: CardThemeData(
          color: Colors.white,
          elevation: 0,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(18),
          ),
        ),
      ),
      home: const LandscapeShell(),
    );
  }
}

class GameItem {
  const GameItem({
    required this.id,
    required this.slug,
    required this.title,
    required this.summary,
    required this.engineMode,
    required this.category,
    required this.categoryLabel,
    required this.coverColor,
    required this.coverUrl,
    required this.authorName,
    required this.playCount,
    required this.likeCount,
    required this.ratingAvg,
    required this.ratingCount,
    required this.onlineCount,
    required this.isFeatured,
    required this.isOfficial,
  });

  final int id;
  final String slug;
  final String title;
  final String summary;
  final String engineMode;
  final String category;
  final String categoryLabel;
  final String coverColor;
  final String coverUrl;
  final String authorName;
  final int playCount;
  final int likeCount;
  final double ratingAvg;
  final int ratingCount;
  final int onlineCount;
  final bool isFeatured;
  final bool isOfficial;

  factory GameItem.fromJson(Map<String, dynamic> j) {
    return GameItem(
      id: (j['id'] as num?)?.toInt() ?? 0,
      slug: (j['slug'] ?? '').toString(),
      title: (j['title'] ?? '').toString(),
      summary: (j['summary'] ?? '').toString(),
      engineMode: (j['engine_mode'] ?? '3d').toString(),
      category: (j['category'] ?? 'adventure').toString(),
      categoryLabel: (j['category_label'] ?? '').toString(),
      coverColor: (j['cover_color'] ?? '#1873d3').toString(),
      coverUrl: (j['cover_url'] ?? '').toString(),
      authorName: (j['author_name'] ?? '').toString(),
      playCount: (j['play_count'] as num?)?.toInt() ?? 0,
      likeCount: (j['like_count'] as num?)?.toInt() ?? 0,
      ratingAvg: (j['rating_avg'] as num?)?.toDouble() ?? 0.0,
      ratingCount: (j['rating_count'] as num?)?.toInt() ?? 0,
      onlineCount: (j['online_count'] as num?)?.toInt() ?? 0,
      isFeatured: j['is_featured'] == true,
      isOfficial: j['is_official'] == true,
    );
  }

  Color parsedColor() {
    final hex = coverColor.replaceFirst('#', '');
    if (hex.length == 6) {
      final val = int.tryParse('FF$hex', radix: 16);
      if (val != null) return Color(val);
    }
    return const Color(0xFF1873D3);
  }
}

class LandscapeShell extends StatefulWidget {
  const LandscapeShell({super.key});

  @override
  State<LandscapeShell> createState() => _LandscapeShellState();
}

class _LandscapeShellState extends State<LandscapeShell> {
  int _index = 0;
  bool _isFullscreen = false;
  int _authSyncEpoch = 0;

  final GlobalKey<_EmbeddedWebPageState> _rankedKey =
      GlobalKey<_EmbeddedWebPageState>();
  final GlobalKey<_EmbeddedWebPageState> _studioKey =
      GlobalKey<_EmbeddedWebPageState>();
  final GlobalKey<_EmbeddedWebPageState> _accountKey =
      GlobalKey<_EmbeddedWebPageState>();

  void _setFullscreen(bool active) {
    if (_isFullscreen == active) return;
    setState(() => _isFullscreen = active);
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
  }

  void _onAuthChanged(int sourceTab) {
    setState(() => _authSyncEpoch++);
    if (sourceTab != 0) _rankedKey.currentState?.reloadRoot();
    if (sourceTab != 2) _studioKey.currentState?.reloadRoot();
    if (sourceTab != 3) _accountKey.currentState?.reloadRoot();
  }

  Future<bool> _handleSystemBack() async {
    if (_isFullscreen) {
      final cur = _activeWebState();
      if (cur != null) {
        await cur.exitWebFullscreen();
        _setFullscreen(false);
        return false;
      }
    }
    final cur = _activeWebState();
    if (cur != null && await cur.tryGoBack()) {
      return false;
    }
    if (_index != 0) {
      setState(() => _index = 0);
      return false;
    }
    return true;
  }

  _EmbeddedWebPageState? _activeWebState() {
    switch (_index) {
      case 0:
        return _rankedKey.currentState;
      case 2:
        return _studioKey.currentState;
      case 3:
        return _accountKey.currentState;
      default:
        return null;
    }
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    final isCompactPhone = size.shortestSide < 560 || size.height < 500;
    final railWidth = isCompactPhone ? 58.0 : 74.0;
    final logoSize = isCompactPhone ? 30.0 : 38.0;

    final pages = <Widget>[
      EmbeddedWebPage(
        key: _rankedKey,
        path: '/?embed=1',
        tabIndex: 0,
        isFullscreen: _isFullscreen,
        onFullscreenChanged: _setFullscreen,
        onAuthChanged: () => _onAuthChanged(0),
      ),
      StorefrontPage(
        compact: isCompactPhone,
        authEpoch: _authSyncEpoch,
      ),
      EmbeddedWebPage(
        key: _studioKey,
        path: '/studio?embed=1',
        tabIndex: 2,
        isFullscreen: _isFullscreen,
        onFullscreenChanged: _setFullscreen,
        onAuthChanged: () => _onAuthChanged(2),
      ),
      EmbeddedWebPage(
        key: _accountKey,
        path: '/account?embed=1',
        tabIndex: 3,
        isFullscreen: _isFullscreen,
        onFullscreenChanged: _setFullscreen,
        onAuthChanged: () => _onAuthChanged(3),
      ),
    ];

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        final shouldExit = await _handleSystemBack();
        if (shouldExit) {
          SystemNavigator.pop();
        }
      },
      child: Scaffold(
        backgroundColor:
            _isFullscreen ? const Color(0xFF141C24) : const Color(0xFFF3F8FE),
        body: Row(
          children: [
            if (!_isFullscreen)
              Container(
                color: const Color(0xFFEBF3FC),
                child: SafeArea(
                  top: false,
                  bottom: false,
                  right: false,
                  child: NavigationRail(
                    minWidth: railWidth,
                    backgroundColor: const Color(0xFFEBF3FC),
                    selectedIndex: _index,
                    onDestinationSelected: (i) {
                      setState(() => _index = i);
                      if (i == 0) {
                        _rankedKey.currentState?.refreshOverviewIfLobby();
                      }
                    },
                    labelType: NavigationRailLabelType.all,
                    selectedLabelTextStyle: TextStyle(
                      fontSize: isCompactPhone ? 10 : 12,
                      fontWeight: FontWeight.w700,
                      color: const Color(0xFF002E5E),
                    ),
                    unselectedLabelTextStyle: TextStyle(
                      fontSize: isCompactPhone ? 10 : 12,
                      fontWeight: FontWeight.w600,
                      color: const Color(0xFF414C59),
                    ),
                    leading: Padding(
                      padding: EdgeInsets.only(
                        top: isCompactPhone ? 8 : 12,
                        bottom: isCompactPhone ? 6 : 12,
                      ),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(9),
                        child: Image.asset(
                          'assets/icon/logo.png',
                          width: logoSize,
                          height: logoSize,
                          fit: BoxFit.cover,
                        ),
                      ),
                    ),
                    destinations: [
                      NavigationRailDestination(
                        padding: EdgeInsets.symmetric(
                          vertical: isCompactPhone ? 2 : 6,
                        ),
                        icon: Icon(
                          Icons.visibility_outlined,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        selectedIcon: Icon(
                          Icons.visibility,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        label: const Text('躲猫猫'),
                      ),
                      NavigationRailDestination(
                        padding: EdgeInsets.symmetric(
                          vertical: isCompactPhone ? 2 : 6,
                        ),
                        icon: Icon(
                          Icons.sports_esports_outlined,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        selectedIcon: Icon(
                          Icons.sports_esports,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        label: const Text('自制图'),
                      ),
                      NavigationRailDestination(
                        padding: EdgeInsets.symmetric(
                          vertical: isCompactPhone ? 2 : 6,
                        ),
                        icon: Icon(
                          Icons.construction_outlined,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        selectedIcon: Icon(
                          Icons.construction,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        label: const Text('创作'),
                      ),
                      NavigationRailDestination(
                        padding: EdgeInsets.symmetric(
                          vertical: isCompactPhone ? 2 : 6,
                        ),
                        icon: Icon(
                          Icons.person_outline,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        selectedIcon: Icon(
                          Icons.person,
                          size: isCompactPhone ? 20 : 24,
                        ),
                        label: const Text('角色'),
                      ),
                    ],
                  ),
                ),
              ),
            Expanded(
              child: SafeArea(
                left: false,
                top: false,
                bottom: false,
                right: !_isFullscreen,
                child: IndexedStack(index: _index, children: pages),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class StorefrontPage extends StatefulWidget {
  const StorefrontPage({
    super.key,
    required this.compact,
    required this.authEpoch,
  });

  final bool compact;
  final int authEpoch;

  @override
  State<StorefrontPage> createState() => _StorefrontPageState();
}

class _StorefrontPageState extends State<StorefrontPage> {
  final TextEditingController _searchCtrl = TextEditingController();
  List<GameItem> _games = const [];
  Map<String, String> _categories = const {
    'parkour': '跑酷闯关',
    'adventure': '冒险探索',
    'action': '动作竞技',
    'puzzle': '解谜益智',
    'arcade': '街机休闲',
    'simulation': '模拟经营',
    'sandbox': '沙盒创造',
  };
  String _sort = 'hot';
  String _mode = 'all';
  String _category = 'all';
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _fetchGames();
  }

  @override
  void didUpdateWidget(covariant StorefrontPage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.authEpoch != widget.authEpoch) {
      _fetchGames();
    }
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _fetchGames() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final params = <String, String>{
        'sort': _sort,
        if (_mode != 'all') 'mode': _mode,
        if (_category != 'all') 'category': _category,
        if (_searchCtrl.text.trim().isNotEmpty) 'q': _searchCtrl.text.trim(),
      };
      final uri = Uri.parse('$kZenGamesBaseUrl/api/v1/games')
          .replace(queryParameters: params);
      final resp = await http.get(uri).timeout(const Duration(seconds: 12));
      if (resp.statusCode != 200) {
        throw Exception('HTTP ${resp.statusCode}');
      }
      final body = jsonDecode(resp.body) as Map<String, dynamic>;
      final rawItems = (body['items'] as List<dynamic>? ?? const []);
      final rawCats = body['categories'] as Map<String, dynamic>?;
      if (!mounted) return;
      setState(() {
        _games = rawItems
            .whereType<Map<String, dynamic>>()
            .map(GameItem.fromJson)
            .toList();
        if (rawCats != null && rawCats.isNotEmpty) {
          _categories = rawCats.map((k, v) => MapEntry(k, v.toString()));
        }
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = '连接失败：$e';
        _loading = false;
      });
    }
  }

  void _openGame(GameItem game) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PlayGameScreen(game: game),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final compact = widget.compact;

    return LayoutBuilder(
      builder: (context, constraints) {
        final w = constraints.maxWidth;
        final cols = w >= 920
            ? 4
            : w >= 540
                ? 3
                : 2;
        final ratio = compact ? 1.32 : 1.18;

        return RefreshIndicator(
          onRefresh: _fetchGames,
          child: CustomScrollView(
            slivers: [
              SliverToBoxAdapter(
                child: Padding(
                  padding: EdgeInsets.fromLTRB(
                    compact ? 10 : 14,
                    compact ? 8 : 12,
                    compact ? 10 : 14,
                    4,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Text(
                            '自制图',
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: compact ? 16 : 18,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: SizedBox(
                              height: compact ? 36 : 40,
                              child: TextField(
                                controller: _searchCtrl,
                                textInputAction: TextInputAction.search,
                                onSubmitted: (_) => _fetchGames(),
                                style: TextStyle(fontSize: compact ? 13 : 14),
                                decoration: InputDecoration(
                                  hintText: '搜索游戏',
                                  filled: true,
                                  fillColor: Colors.white,
                                  isDense: true,
                                  contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 12,
                                    vertical: 8,
                                  ),
                                  prefixIcon:
                                      const Icon(Icons.search, size: 18),
                                  border: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(999),
                                    borderSide: const BorderSide(
                                      color: Color(0xFFBFD0E2),
                                    ),
                                  ),
                                  enabledBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(999),
                                    borderSide: const BorderSide(
                                      color: Color(0xFFBFD0E2),
                                    ),
                                  ),
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(width: 4),
                          IconButton(
                            tooltip: '刷新',
                            visualDensity: VisualDensity.compact,
                            onPressed: _fetchGames,
                            icon: const Icon(Icons.refresh, size: 20),
                          ),
                        ],
                      ),
                      SizedBox(height: compact ? 6 : 8),
                      SingleChildScrollView(
                        scrollDirection: Axis.horizontal,
                        child: Row(
                          children: [
                            _filterChip('热门', _sort == 'hot', () {
                              setState(() => _sort = 'hot');
                              _fetchGames();
                            }),
                            _filterChip('评分', _sort == 'rating', () {
                              setState(() => _sort = 'rating');
                              _fetchGames();
                            }),
                            _filterChip('最新', _sort == 'newest', () {
                              setState(() => _sort = 'newest');
                              _fetchGames();
                            }),
                            const SizedBox(width: 6),
                            _filterChip('全部', _mode == 'all', () {
                              setState(() => _mode = 'all');
                              _fetchGames();
                            }),
                            _filterChip('3D', _mode == '3d', () {
                              setState(() => _mode = '3d');
                              _fetchGames();
                            }),
                            _filterChip('2D', _mode == '2d', () {
                              setState(() => _mode = '2d');
                              _fetchGames();
                            }),
                            const SizedBox(width: 6),
                            _filterChip('全部分类', _category == 'all', () {
                              setState(() => _category = 'all');
                              _fetchGames();
                            }),
                            ..._categories.entries.map(
                              (e) => _filterChip(
                                e.value,
                                _category == e.key,
                                () {
                                  setState(() => _category = e.key);
                                  _fetchGames();
                                },
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              if (_loading)
                const SliverFillRemaining(
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                SliverFillRemaining(
                  child: Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: 10),
                        FilledButton(
                          onPressed: _fetchGames,
                          child: const Text('重试'),
                        ),
                      ],
                    ),
                  ),
                )
              else if (_games.isEmpty)
                const SliverFillRemaining(
                  child: Center(child: Text('暂无自制作品')),
                )
              else
                SliverPadding(
                  padding: EdgeInsets.fromLTRB(
                    compact ? 10 : 14,
                    4,
                    compact ? 10 : 14,
                    14,
                  ),
                  sliver: SliverGrid(
                    gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: cols,
                      mainAxisSpacing: compact ? 8 : 12,
                      crossAxisSpacing: compact ? 8 : 12,
                      childAspectRatio: ratio,
                    ),
                    delegate: SliverChildBuilderDelegate(
                      (context, idx) {
                        final g = _games[idx];
                        return _GameTileCard(
                          game: g,
                          compact: compact,
                          onTap: () => _openGame(g),
                        );
                      },
                      childCount: _games.length,
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }

  Widget _filterChip(String label, bool selected, VoidCallback onTap) {
    return Padding(
      padding: const EdgeInsets.only(right: 6),
      child: ChoiceChip(
        label: Text(
          label,
          style: TextStyle(fontSize: widget.compact ? 12 : 13),
        ),
        visualDensity: VisualDensity.compact,
        materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
        selected: selected,
        onSelected: (_) => onTap(),
        showCheckmark: false,
      ),
    );
  }
}

class _GameTileCard extends StatelessWidget {
  const _GameTileCard({
    required this.game,
    required this.compact,
    required this.onTap,
  });

  final GameItem game;
  final bool compact;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final fullCover = game.coverUrl.isNotEmpty
        ? (game.coverUrl.startsWith('http')
            ? game.coverUrl
            : '$kZenGamesBaseUrl${game.coverUrl}')
        : '';

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              flex: 5,
              child: Container(
                color: game.parsedColor(),
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    if (fullCover.isNotEmpty)
                      Image.network(
                        fullCover,
                        fit: BoxFit.cover,
                        errorBuilder: (_, __, ___) => _placeholder(),
                      )
                    else
                      _placeholder(),
                    Positioned(
                      top: 6,
                      left: 6,
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 7,
                          vertical: 2,
                        ),
                        decoration: BoxDecoration(
                          color: const Color(0xCC25303B),
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          game.engineMode.toUpperCase(),
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 10,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            Expanded(
              flex: 3,
              child: Padding(
                padding: EdgeInsets.symmetric(
                  horizontal: compact ? 8 : 10,
                  vertical: compact ? 5 : 8,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      game.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontWeight: FontWeight.w700,
                        fontSize: compact ? 12 : 13,
                      ),
                    ),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Expanded(
                          child: Text(
                            game.authorName,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: compact ? 10 : 11,
                              color: const Color(0xFF6F7C8C),
                            ),
                          ),
                        ),
                        if (game.ratingCount > 0)
                          Padding(
                            padding: const EdgeInsets.only(right: 5),
                            child: Text(
                              '★ ${game.ratingAvg.toStringAsFixed(1)}',
                              style: TextStyle(
                                fontSize: compact ? 10 : 11,
                                fontWeight: FontWeight.w700,
                                color: const Color(0xFFB46900),
                              ),
                            ),
                          ),
                        if (game.onlineCount > 0)
                          Padding(
                            padding: const EdgeInsets.only(right: 5),
                            child: Text(
                              '● ${game.onlineCount}',
                              style: TextStyle(
                                fontSize: compact ? 10 : 11,
                                fontWeight: FontWeight.w700,
                                color: const Color(0xFF146C2E),
                              ),
                            ),
                          ),
                        Text(
                          '▶ ${game.playCount}',
                          style: TextStyle(
                            fontSize: compact ? 10 : 11,
                            fontWeight: FontWeight.w600,
                            color: const Color(0xFF1873D3),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _placeholder() {
    return Center(
      child: Icon(
        game.engineMode == '3d' ? Icons.view_in_ar : Icons.layers,
        color: Colors.white,
        size: compact ? 26 : 32,
      ),
    );
  }
}

class PlayGameScreen extends StatefulWidget {
  const PlayGameScreen({super.key, required this.game});

  final GameItem game;

  @override
  State<PlayGameScreen> createState() => _PlayGameScreenState();
}

class _PlayGameScreenState extends State<PlayGameScreen> {
  late final WebViewController _controller;
  bool _loading = true;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..enableZoom(false)
      ..setUserAgent(kAppUserAgent)
      ..setBackgroundColor(const Color(0xFF141C24))
      ..addJavaScriptChannel(
        'ZenAppBridge',
        onMessageReceived: (msg) {
          try {
            final data = jsonDecode(msg.message);
            if (data is Map && data['type'] == 'close' && mounted) {
              Navigator.of(context).pop();
            }
          } catch (_) {}
        },
      )
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageStarted: (_) {
            if (mounted) {
              setState(() {
                _loading = true;
                _loadError = null;
              });
            }
          },
          onPageFinished: (_) {
            if (mounted) setState(() => _loading = false);
          },
          onWebResourceError: (err) {
            if (err.isForMainFrame == true && mounted) {
              setState(() {
                _loading = false;
                _loadError = '加载失败：${err.description}';
              });
            }
          },
        ),
      )
      ..loadRequest(
        Uri.parse(
          '$kZenGamesBaseUrl/play/${widget.game.slug}?embed=1&app_back=1',
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    final topPad = MediaQuery.paddingOf(context).top;
    final leftPad = MediaQuery.paddingOf(context).left;

    return Scaffold(
      backgroundColor: const Color(0xFF141C24),
      body: Stack(
        children: [
          Positioned.fill(child: WebViewWidget(controller: _controller)),
          if (_loading) const Center(child: CircularProgressIndicator()),
          if (_loadError != null)
            Center(
              child: Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(_loadError!),
                    const SizedBox(height: 10),
                    FilledButton(
                      onPressed: () => _controller.reload(),
                      child: const Text('重试'),
                    ),
                  ],
                ),
              ),
            ),
          Positioned(
            left: (leftPad > 0 ? leftPad : 8),
            top: (topPad > 0 ? topPad : 6),
            child: Material(
              color: const Color(0xCC141C24),
              borderRadius: BorderRadius.circular(999),
              child: InkWell(
                borderRadius: BorderRadius.circular(999),
                onTap: () => Navigator.of(context).pop(),
                child: const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.arrow_back, color: Colors.white, size: 15),
                      SizedBox(width: 4),
                      Text(
                        '返回',
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class EmbeddedWebPage extends StatefulWidget {
  const EmbeddedWebPage({
    super.key,
    required this.path,
    required this.tabIndex,
    required this.isFullscreen,
    required this.onFullscreenChanged,
    required this.onAuthChanged,
  });

  final String path;
  final int tabIndex;
  final bool isFullscreen;
  final ValueChanged<bool> onFullscreenChanged;
  final VoidCallback onAuthChanged;

  @override
  State<EmbeddedWebPage> createState() => _EmbeddedWebPageState();
}

class _EmbeddedWebPageState extends State<EmbeddedWebPage> {
  late final WebViewController _controller;
  bool _loading = true;
  bool _canGoBack = false;
  String? _loadError;
  String _lastUrl = '';

  @override
  void initState() {
    super.initState();
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..enableZoom(false)
      ..setUserAgent(kAppUserAgent)
      ..setBackgroundColor(const Color(0xFFF3F8FE))
      ..addJavaScriptChannel(
        'ZenAppBridge',
        onMessageReceived: _onBridgeMessage,
      )
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageStarted: (url) {
            if (mounted) {
              setState(() {
                _loading = true;
                _loadError = null;
              });
            }
            if (url.contains('/auth/callback') || url.contains('/logout')) {
              Future<void>.delayed(const Duration(milliseconds: 700), () {
                if (mounted) widget.onAuthChanged();
              });
            }
          },
          onPageFinished: (url) async {
            final canBack = await _controller.canGoBack();
            final isRoot = _isRootTabUrl(url);
            if (_lastUrl.contains('/auth/') &&
                url.startsWith(kZenGamesBaseUrl) &&
                !url.contains('/auth/')) {
              widget.onAuthChanged();
            }
            _lastUrl = url;
            if (mounted) {
              setState(() {
                _loading = false;
                _canGoBack = canBack && !isRoot;
              });
            }
          },
          onWebResourceError: (err) {
            if (err.isForMainFrame == true && mounted) {
              setState(() {
                _loading = false;
                _loadError = '网络加载失败：${err.description}';
              });
            }
          },
        ),
      )
      ..loadRequest(Uri.parse('$kZenGamesBaseUrl${widget.path}'));
  }

  bool _isRootTabUrl(String url) {
    final uri = Uri.tryParse(url);
    if (uri == null) return true;
    final cleanTarget = Uri.parse('$kZenGamesBaseUrl${widget.path}');
    if (uri.host != cleanTarget.host) return false;
    final p = uri.path.isEmpty ? '/' : uri.path;
    final tp = cleanTarget.path.isEmpty ? '/' : cleanTarget.path;
    return p == tp || (tp == '/' && p == '/ranked');
  }

  void _onBridgeMessage(JavaScriptMessage msg) {
    try {
      final data = jsonDecode(msg.message);
      if (data is! Map) return;
      final type = data['type'];
      if (type == 'fullscreen') {
        widget.onFullscreenChanged(data['active'] == true);
      } else if (type == 'auth_changed') {
        widget.onAuthChanged();
      }
    } catch (_) {}
  }

  void reloadRoot() {
    _controller.loadRequest(Uri.parse('$kZenGamesBaseUrl${widget.path}'));
  }

  void refreshOverviewIfLobby() {
    _controller
        .runJavaScript(
          'document.getElementById("rk-lb-refresh")?.click();',
        )
        .catchError((_) {});
  }

  Future<void> exitWebFullscreen() async {
    try {
      await _controller.runJavaScript(
        'document.getElementById("rk-hud-exit-fs")?.click();',
      );
    } catch (_) {}
  }

  Future<bool> tryGoBack() async {
    if (await _controller.canGoBack() && !_isRootTabUrl(_lastUrl)) {
      await _controller.goBack();
      return true;
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        Positioned.fill(child: WebViewWidget(controller: _controller)),
        if (_loading) const Center(child: CircularProgressIndicator()),
        if (_loadError != null)
          Center(
            child: Container(
              margin: const EdgeInsets.all(20),
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(16),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(_loadError!, textAlign: TextAlign.center),
                  const SizedBox(height: 10),
                  FilledButton(
                    onPressed: reloadRoot,
                    child: const Text('重试'),
                  ),
                ],
              ),
            ),
          ),
        if (_canGoBack && !widget.isFullscreen)
          Positioned(
            left: 8,
            top: 8,
            child: Material(
              color: const Color(0xCC141C24),
              borderRadius: BorderRadius.circular(999),
              child: InkWell(
                borderRadius: BorderRadius.circular(999),
                onTap: () => _controller.goBack(),
                child: const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.arrow_back, color: Colors.white, size: 15),
                      SizedBox(width: 4),
                      Text(
                        '返回',
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}
