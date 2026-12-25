import 'dart:convert';

// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:webview_flutter/webview_flutter.dart';

const String kZenGamesBaseUrl = String.fromEnvironment(
  'ZENGAMES_BASE_URL',
  defaultValue: 'https://zenlc.cn:760',
);

void main() {
  WidgetsFlutterBinding.ensureInitialized();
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
        ),
        cardTheme: CardThemeData(
          color: Colors.white,
          elevation: 0,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(22),
          ),
        ),
      ),
      home: const AdaptiveShell(),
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

class AdaptiveShell extends StatefulWidget {
  const AdaptiveShell({super.key});

  @override
  State<AdaptiveShell> createState() => _AdaptiveShellState();
}

class _AdaptiveShellState extends State<AdaptiveShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final isTablet = MediaQuery.sizeOf(context).width >= 720;

    final pages = <Widget>[
      const StorefrontPage(),
      const EmbeddedWebPage(
        title: '开发者工坊',
        path: '/studio',
      ),
      const EmbeddedWebPage(
        title: '角色与账号',
        path: '/account',
      ),
    ];

    if (isTablet) {
      return Scaffold(
        body: SafeArea(
          child: Row(
            children: [
              NavigationRail(
                backgroundColor: const Color(0xFFEBF3FC),
                selectedIndex: _index,
                onDestinationSelected: (i) => setState(() => _index = i),
                labelType: NavigationRailLabelType.all,
                leading: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: Image.asset(
                      'assets/icon/logo.png',
                      width: 40,
                      height: 40,
                      fit: BoxFit.cover,
                    ),
                  ),
                ),
                destinations: const [
                  NavigationRailDestination(
                    icon: Icon(Icons.sports_esports_outlined),
                    selectedIcon: Icon(Icons.sports_esports),
                    label: Text('游戏大厅'),
                  ),
                  NavigationRailDestination(
                    icon: Icon(Icons.construction_outlined),
                    selectedIcon: Icon(Icons.construction),
                    label: Text('开发工坊'),
                  ),
                  NavigationRailDestination(
                    icon: Icon(Icons.person_outline),
                    selectedIcon: Icon(Icons.person),
                    label: Text('角色我的'),
                  ),
                ],
              ),
              Expanded(child: IndexedStack(index: _index, children: pages)),
            ],
          ),
        ),
      );
    }

    return Scaffold(
      body: IndexedStack(index: _index, children: pages),
      bottomNavigationBar: NavigationBar(
        backgroundColor: Colors.white,
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(
            icon: Icon(Icons.sports_esports_outlined),
            selectedIcon: Icon(Icons.sports_esports),
            label: '游戏大厅',
          ),
          NavigationDestination(
            icon: Icon(Icons.construction_outlined),
            selectedIcon: Icon(Icons.construction),
            label: '创作',
          ),
          NavigationDestination(
            icon: Icon(Icons.person_outline),
            selectedIcon: Icon(Icons.person),
            label: '我的',
          ),
        ],
      ),
    );
  }
}

class StorefrontPage extends StatefulWidget {
  const StorefrontPage({super.key});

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
      setState(() {
        _error = '连接 ZenGames 服务器失败：$e';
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
    final width = MediaQuery.sizeOf(context).width;
    final cols = width >= 1100
        ? 4
        : width >= 760
            ? 3
            : 2;

    return Scaffold(
      appBar: AppBar(
        titleSpacing: 16,
        title: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: Image.asset(
                'assets/icon/logo.png',
                width: 30,
                height: 30,
                fit: BoxFit.cover,
              ),
            ),
            const SizedBox(width: 10),
            const Text(
              'ZenGames',
              style: TextStyle(fontWeight: FontWeight.w800),
            ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: '刷新列表',
            onPressed: _fetchGames,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _fetchGames,
        child: CustomScrollView(
          slivers: [
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SearchBar(
                      controller: _searchCtrl,
                      hintText: '搜索游戏',
                      elevation: const WidgetStatePropertyAll(0),
                      backgroundColor:
                          const WidgetStatePropertyAll(Colors.white),
                      leading: const Icon(Icons.search),
                      trailing: [
                        if (_searchCtrl.text.isNotEmpty)
                          IconButton(
                            icon: const Icon(Icons.clear),
                            onPressed: () {
                              _searchCtrl.clear();
                              _fetchGames();
                            },
                          ),
                      ],
                      onSubmitted: (_) => _fetchGames(),
                    ),
                    const SizedBox(height: 12),
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        children: [
                          _filterChip('热门', _sort == 'hot', () {
                            setState(() => _sort = 'hot');
                            _fetchGames();
                          }),
                          _filterChip('最新', _sort == 'newest', () {
                            setState(() => _sort = 'newest');
                            _fetchGames();
                          }),
                          _filterChip('精选', _sort == 'featured', () {
                            setState(() => _sort = 'featured');
                            _fetchGames();
                          }),
                          const SizedBox(width: 10),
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
                        ],
                      ),
                    ),
                    const SizedBox(height: 8),
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        children: [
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
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        FilledButton(
                          onPressed: _fetchGames,
                          child: const Text('重试连接'),
                        ),
                      ],
                    ),
                  ),
                ),
              )
            else if (_games.isEmpty)
              const SliverFillRemaining(
                child: Center(child: Text('暂无匹配作品')),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                sliver: SliverGrid(
                  gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: cols,
                    mainAxisSpacing: 14,
                    crossAxisSpacing: 14,
                    childAspectRatio: 1.05,
                  ),
                  delegate: SliverChildBuilderDelegate(
                    (context, idx) {
                      final g = _games[idx];
                      return _GameTileCard(
                        game: g,
                        onTap: () => _openGame(g),
                      );
                    },
                    childCount: _games.length,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _filterChip(String label, bool selected, VoidCallback onTap) {
    return Padding(
      padding: const EdgeInsets.only(right: 6),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) => onTap(),
        showCheckmark: false,
      ),
    );
  }
}

class _GameTileCard extends StatelessWidget {
  const _GameTileCard({required this.game, required this.onTap});

  final GameItem game;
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
                      top: 8,
                      left: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 8,
                          vertical: 3,
                        ),
                        decoration: BoxDecoration(
                          color: const Color(0xFF25303B),
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          game.engineMode.toUpperCase(),
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 11,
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
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      game.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontWeight: FontWeight.w700,
                        fontSize: 14,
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
                            style: const TextStyle(
                              fontSize: 12,
                              color: Color(0xFF6F7C8C),
                            ),
                          ),
                        ),
                        if (game.onlineCount > 0)
                          Padding(
                            padding: const EdgeInsets.only(right: 6),
                            child: Text(
                              '● ${game.onlineCount}',
                              style: const TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w700,
                                color: Color(0xFF146C2E),
                              ),
                            ),
                          ),
                        Text(
                          '▶ ${game.playCount}',
                          style: const TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF1873D3),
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
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            game.engineMode == '3d' ? Icons.view_in_ar : Icons.layers,
            color: Colors.white,
            size: 32,
          ),
          const SizedBox(height: 6),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Text(
              game.title,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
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

  @override
  void initState() {
    super.initState();
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(const Color(0xFF141C24))
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageFinished: (_) {
            if (mounted) setState(() => _loading = false);
          },
        ),
      )
      ..loadRequest(
        Uri.parse('$kZenGamesBaseUrl/play/${widget.game.slug}?embed=1'),
      );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.game.title),
        actions: [
          IconButton(
            tooltip: '重新加载',
            onPressed: () => _controller.reload(),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: Stack(
        children: [
          WebViewWidget(controller: _controller),
          if (_loading) const Center(child: CircularProgressIndicator()),
        ],
      ),
    );
  }
}

class EmbeddedWebPage extends StatefulWidget {
  const EmbeddedWebPage({
    super.key,
    required this.title,
    required this.path,
  });

  final String title;
  final String path;

  @override
  State<EmbeddedWebPage> createState() => _EmbeddedWebPageState();
}

class _EmbeddedWebPageState extends State<EmbeddedWebPage> {
  late final WebViewController _controller;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(const Color(0xFFF3F8FE))
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageFinished: (_) {
            if (mounted) setState(() => _loading = false);
          },
        ),
      )
      ..loadRequest(Uri.parse('$kZenGamesBaseUrl${widget.path}'));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title),
        actions: [
          IconButton(
            tooltip: '刷新',
            onPressed: () => _controller.reload(),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: Stack(
        children: [
          WebViewWidget(controller: _controller),
          if (_loading) const Center(child: CircularProgressIndicator()),
        ],
      ),
    );
  }
}
