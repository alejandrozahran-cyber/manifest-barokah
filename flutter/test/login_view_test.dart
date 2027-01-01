import 'package:barokah_manifest/login_view.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _username = Key('login-username');
const _password = Key('login-password');
const _eye = Key('login-password-visibility');
const _submit = Key('login-submit');

void main() {
  testWidgets('nama pengguna, kata sandi dan aksi keyboard berfungsi', (
    tester,
  ) async {
    final username = TextEditingController();
    final password = TextEditingController();
    addTearDown(username.dispose);
    addTearDown(password.dispose);
    var submits = 0;
    var changes = 0;
    await tester.pumpWidget(
      MaterialApp(
        home: ManifestLoginView(
          username: username,
          password: password,
          onSubmit: () => submits++,
          onInputChanged: () => changes++,
        ),
      ),
    );
    await tester.ensureVisible(find.byKey(_username));
    await tester.enterText(find.byKey(_username), 'nama-uji');
    await tester.testTextInput.receiveAction(TextInputAction.next);
    await tester.pump();
    expect(
      tester.widget<TextField>(find.byKey(_password)).focusNode!.hasFocus,
      isTrue,
    );
    await tester.enterText(find.byKey(_password), 'teks-uji-saja');
    expect(tester.widget<TextField>(find.byKey(_password)).obscureText, isTrue);
    await tester.ensureVisible(find.byKey(_eye));
    await tester.tap(find.byKey(_eye));
    await tester.pump();
    expect(
      tester.widget<TextField>(find.byKey(_password)).obscureText,
      isFalse,
    );
    expect(find.byTooltip('Sembunyikan kata sandi'), findsOneWidget);
    await tester.tap(find.byKey(_eye));
    await tester.pump();
    expect(tester.widget<TextField>(find.byKey(_password)).obscureText, isTrue);
    expect(password.text, 'teks-uji-saja');
    expect(username.text, 'nama-uji');
    expect(changes, 2);
    await tester.tap(find.byKey(_password));
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pump();
    expect(submits, 1);
  });

  testWidgets('saat sibuk tidak menerima submit lagi dan sandi disamarkan', (
    tester,
  ) async {
    final username = TextEditingController();
    final password = TextEditingController();
    addTearDown(username.dispose);
    addTearDown(password.dispose);
    var busy = false;
    var submissions = 0;
    await tester.pumpWidget(
      MaterialApp(
        home: StatefulBuilder(
          builder: (context, setState) => ManifestLoginView(
            username: username,
            password: password,
            busy: busy,
            checkingSession: !busy,
            onInputChanged: () {},
            onSubmit: () {
              submissions++;
              setState(() => busy = true);
            },
          ),
        ),
      ),
    );
    expect(find.text('Memeriksa sesi tersimpan…'), findsOneWidget);
    await tester.ensureVisible(find.byKey(_eye));
    await tester.tap(find.byKey(_eye));
    await tester.pump();
    expect(
      tester.widget<TextField>(find.byKey(_password)).obscureText,
      isFalse,
    );
    await tester.ensureVisible(find.byKey(_submit));
    await tester.tap(find.byKey(_submit));
    await tester.pump();
    expect(find.text('Memproses…'), findsOneWidget);
    expect(tester.widget<TextField>(find.byKey(_username)).enabled, isFalse);
    expect(tester.widget<TextField>(find.byKey(_password)).enabled, isFalse);
    expect(tester.widget<TextField>(find.byKey(_password)).obscureText, isTrue);
    expect(tester.widget<IconButton>(find.byKey(_eye)).onPressed, isNull);
    expect(tester.widget<FilledButton>(find.byKey(_submit)).onPressed, isNull);
    expect(submissions, 1);
  });

  testWidgets('320px dan teks besar tetap dapat digulir sampai tombol', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(320, 560);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final username = TextEditingController();
    final password = TextEditingController();
    addTearDown(username.dispose);
    addTearDown(password.dispose);
    var submissions = 0;
    await tester.pumpWidget(
      MaterialApp(
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(
            textScaler: const TextScaler.linear(1.6),
            viewInsets: const EdgeInsets.only(bottom: 220),
          ),
          child: child!,
        ),
        home: ManifestLoginView(
          username: username,
          password: password,
          errorMessage: 'Periksa nama pengguna dan kata sandi Anda.',
          onInputChanged: () {},
          onSubmit: () => submissions++,
        ),
      ),
    );
    await tester.ensureVisible(find.byKey(_submit));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('login-error')), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.tap(find.byKey(_submit));
    await tester.pump();
    expect(submissions, 1);
    expect(tester.takeException(), isNull);
  });

  testWidgets('sukses tetap mengunci submit saat berganti halaman', (
    tester,
  ) async {
    final username = TextEditingController();
    final password = TextEditingController();
    addTearDown(username.dispose);
    addTearDown(password.dispose);
    await tester.pumpWidget(
      MaterialApp(
        home: ManifestLoginView(
          username: username,
          password: password,
          signedIn: true,
          onInputChanged: () {},
          onSubmit: () => fail('submit saat sukses tidak boleh dipanggil'),
        ),
      ),
    );
    expect(find.text('Login berhasil'), findsOneWidget);
    expect(find.text('Menyiapkan ruang kerja Anda…'), findsOneWidget);
    expect(tester.widget<FilledButton>(find.byKey(_submit)).onPressed, isNull);
  });
}
