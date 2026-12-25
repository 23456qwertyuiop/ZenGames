import 'package:flutter_test/flutter_test.dart';
import 'package:zengames_app/main.dart';

void main() {
  testWidgets('ZenGames app renders', (WidgetTester tester) async {
    await tester.pumpWidget(const ZenGamesApp());
    expect(find.text('ZenGames'), findsOneWidget);
  });
}
