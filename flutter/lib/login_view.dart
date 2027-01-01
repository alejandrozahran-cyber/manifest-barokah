import 'package:flutter/material.dart';

/// Presentasi login saja. Pemilik controller, validasi kredensial dan
/// penyimpanan sesi tetap di LoginScreen; widget ini tidak mengakses API.
class ManifestLoginView extends StatefulWidget {
  const ManifestLoginView({
    super.key,
    required this.username,
    required this.password,
    required this.onSubmit,
    required this.onInputChanged,
    this.busy = false,
    this.checkingSession = false,
    this.signedIn = false,
    this.errorMessage,
  });

  final TextEditingController username;
  final TextEditingController password;
  final VoidCallback onSubmit;
  final VoidCallback onInputChanged;
  final bool busy;
  final bool checkingSession;
  final bool signedIn;
  final String? errorMessage;

  @override
  State<ManifestLoginView> createState() => _ManifestLoginViewState();
}

class _ManifestLoginViewState extends State<ManifestLoginView> {
  static const _background = Color(0xFFF4F7FA);
  static const _navy = Color(0xFF06283D);
  static const _muted = Color(0xFF516676);
  static const _blue = Color(0xFF006AA8);
  static const _azure = Color(0xFF00AAFF);
  static const _yellow = Color(0xFFFFBC11);
  static const _border = Color(0xFFDCE7EF);

  final _passwordFocus = FocusNode();
  bool _hidePassword = true;

  bool get _disabled => widget.busy || widget.signedIn;

  @override
  void dispose() {
    _passwordFocus.dispose();
    super.dispose();
  }

  @override
  void didUpdateWidget(ManifestLoginView oldWidget) {
    super.didUpdateWidget(oldWidget);
    // Jangan biarkan kata sandi tetap terlihat setelah mencoba masuk.
    if (widget.busy && !oldWidget.busy) {
      _hidePassword = true;
    }
  }

  void _submit() {
    if (_disabled) return;
    FocusScope.of(context).unfocus();
    widget.onSubmit();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: _background,
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final narrow = constraints.maxWidth < 360;
            final horizontal = narrow ? 16.0 : 24.0;
            return SingleChildScrollView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: EdgeInsets.symmetric(
                horizontal: horizontal,
                vertical: 24,
              ),
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  minHeight: (constraints.maxHeight - 48)
                      .clamp(0.0, double.infinity)
                      .toDouble(),
                ),
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 440),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        _brandHeader(narrow),
                        const SizedBox(height: 26),
                        _panel(narrow),
                        const SizedBox(height: 20),
                        _footer(),
                      ],
                    ),
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  Widget _brandHeader(bool narrow) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Align(
        alignment: Alignment.centerLeft,
        child: Image.asset(
          'assets/logo-barokah.png',
          key: const Key('login-official-logo'),
          width: narrow ? 144 : 164,
          fit: BoxFit.contain,
          semanticLabel: 'Barokah Tour dan Travel',
        ),
      ),
      const SizedBox(height: 22),
      Row(
        children: [
          Container(
            width: 26,
            height: 4,
            decoration: BoxDecoration(
              color: _azure,
              borderRadius: BorderRadius.circular(4),
            ),
          ),
          const SizedBox(width: 4),
          Container(
            width: 7,
            height: 4,
            decoration: BoxDecoration(
              color: _yellow,
              borderRadius: BorderRadius.circular(4),
            ),
          ),
          const SizedBox(width: 10),
          const Flexible(
            child: Text(
              'PORTAL INTERNAL',
              style: TextStyle(
                color: _blue,
                fontSize: 10.5,
                letterSpacing: 1.2,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
      const SizedBox(height: 12),
      Semantics(
        header: true,
        child: Text(
          'Barokah Manifest',
          style: TextStyle(
            color: _navy,
            fontSize: narrow ? 28 : 32,
            height: 1.15,
            letterSpacing: -0.9,
            fontWeight: FontWeight.w800,
          ),
        ),
      ),
      const SizedBox(height: 8),
      const Text(
        'Kelola trip, peserta, dan laporan perjalanan dalam satu aplikasi.',
        style: TextStyle(
          color: _muted,
          fontSize: 13,
          height: 1.6,
          fontWeight: FontWeight.w500,
        ),
      ),
    ],
  );

  Widget _panel(bool narrow) => Container(
    padding: EdgeInsets.all(narrow ? 18 : 24),
    decoration: BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(24),
      border: Border.all(color: _border),
      boxShadow: const [
        BoxShadow(
          color: Color(0x0D123C58),
          blurRadius: 28,
          offset: Offset(0, 12),
        ),
      ],
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          header: true,
          child: const Text(
            'Masuk ke akun',
            style: TextStyle(
              color: _navy,
              fontSize: 21,
              fontWeight: FontWeight.w700,
              letterSpacing: -0.45,
              height: 1.25,
            ),
          ),
        ),
        const SizedBox(height: 6),
        const Text(
          'Gunakan akun kerja Barokah Tour Indonesia Anda.',
          style: TextStyle(
            color: _muted,
            fontSize: 12.5,
            height: 1.55,
            fontWeight: FontWeight.w500,
          ),
        ),
        const SizedBox(height: 22),
        _field(
          controller: widget.username,
          key: const Key('login-username'),
          label: 'Nama pengguna',
          hint: 'Masukkan nama pengguna',
          icon: Icons.person_outline_rounded,
          textInputAction: TextInputAction.next,
          onSubmitted: (_) {
            if (!_disabled) _passwordFocus.requestFocus();
          },
        ),
        const SizedBox(height: 16),
        _field(
          controller: widget.password,
          key: const Key('login-password'),
          label: 'Kata sandi',
          hint: 'Masukkan kata sandi',
          icon: Icons.lock_outline_rounded,
          focusNode: _passwordFocus,
          password: true,
          textInputAction: TextInputAction.done,
          onSubmitted: (_) => _submit(),
        ),
        if (widget.errorMessage != null) ...[
          const SizedBox(height: 16),
          _error(widget.errorMessage!),
        ],
        const SizedBox(height: 20),
        FilledButton(
          key: const Key('login-submit'),
          onPressed: _disabled ? null : _submit,
          style: FilledButton.styleFrom(
            backgroundColor: _blue,
            foregroundColor: Colors.white,
            disabledBackgroundColor: const Color(0xFFD6E8F3),
            disabledForegroundColor: _navy,
            padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 15),
            minimumSize: const Size.fromHeight(54),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(14),
            ),
            textStyle: const TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w700,
            ),
          ),
          child: Semantics(
            liveRegion: true,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (widget.signedIn)
                  const Icon(Icons.check_circle_outline_rounded, size: 20)
                else if (widget.busy)
                  const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: _navy,
                    ),
                  )
                else
                  const Icon(Icons.login_rounded, size: 20),
                const SizedBox(width: 10),
                Flexible(
                  child: Text(
                    widget.signedIn
                        ? 'Login berhasil'
                        : widget.busy
                        ? 'Memproses…'
                        : 'Masuk',
                    textAlign: TextAlign.center,
                  ),
                ),
              ],
            ),
          ),
        ),
        if (widget.signedIn || widget.checkingSession) ...[
          const SizedBox(height: 12),
          Semantics(
            liveRegion: true,
            child: Text(
              widget.signedIn
                  ? 'Menyiapkan ruang kerja Anda…'
                  : 'Memeriksa sesi tersimpan…',
              textAlign: TextAlign.center,
              style: const TextStyle(color: _muted, fontSize: 12, height: 1.5),
            ),
          ),
        ],
      ],
    ),
  );

  Widget _field({
    required TextEditingController controller,
    required Key key,
    required String label,
    required String hint,
    required IconData icon,
    required TextInputAction textInputAction,
    required ValueChanged<String> onSubmitted,
    FocusNode? focusNode,
    bool password = false,
  }) {
    // Material TextField floating label stays visible when filled. New users
    // don't have to remember which field is which once they start typing.
    return TextField(
      key: key,
      controller: controller,
      focusNode: focusNode,
      enabled: !_disabled,
      textInputAction: textInputAction,
      textCapitalization: TextCapitalization.none,
      keyboardType: password
          ? TextInputType.visiblePassword
          : TextInputType.text,
      autocorrect: false,
      enableSuggestions: false,
      obscureText: password && _hidePassword,
      onChanged: (_) => widget.onInputChanged(),
      onSubmitted: onSubmitted,
      style: const TextStyle(
        color: _navy,
        fontWeight: FontWeight.w500,
        fontSize: 14,
      ),
      decoration: InputDecoration(
        labelText: label,
        hintText: hint,
        floatingLabelBehavior: FloatingLabelBehavior.always,
        labelStyle: const TextStyle(color: _muted, fontSize: 13),
        floatingLabelStyle: const TextStyle(
          color: _blue,
          fontWeight: FontWeight.w600,
        ),
        hintStyle: const TextStyle(color: _muted, fontSize: 12.5),
        prefixIcon: Icon(icon, color: _muted, size: 21),
        suffixIcon: password
            ? IconButton(
                key: const Key('login-password-visibility'),
                tooltip: _hidePassword
                    ? 'Tampilkan kata sandi'
                    : 'Sembunyikan kata sandi',
                onPressed: _disabled
                    ? null
                    : () => setState(() => _hidePassword = !_hidePassword),
                icon: Icon(
                  _hidePassword
                      ? Icons.visibility_outlined
                      : Icons.visibility_off_outlined,
                  size: 21,
                  color: _muted,
                ),
              )
            : null,
        filled: true,
        fillColor: _disabled
            ? const Color(0xFFF4F7FA)
            : const Color(0xFFFAFCFD),
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 14,
          vertical: 17,
        ),
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(13)),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(13),
          borderSide: const BorderSide(color: _border),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(13),
          borderSide: const BorderSide(color: _blue, width: 1.5),
        ),
        disabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(13),
          borderSide: const BorderSide(color: _border),
        ),
      ),
    );
  }

  Widget _error(String message) => Semantics(
    liveRegion: true,
    child: Container(
      key: const Key('login-error'),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: const Color(0xFFFFF3F3),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFF1C9C9)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            Icons.info_outline_rounded,
            color: Color(0xFF9A2D2D),
            size: 19,
          ),
          const SizedBox(width: 9),
          Expanded(
            child: Text(
              message,
              style: const TextStyle(
                color: Color(0xFF8D2727),
                fontSize: 12.5,
                height: 1.5,
              ),
            ),
          ),
        ],
      ),
    ),
  );

  Widget _footer() => const Column(
    children: [
      Text(
        'Khusus tim Barokah Tour Indonesia',
        textAlign: TextAlign.center,
        style: TextStyle(
          color: _muted,
          fontWeight: FontWeight.w600,
          fontSize: 12,
        ),
      ),
      SizedBox(height: 4),
      Text(
        'manifest.barokahevent.com',
        textAlign: TextAlign.center,
        style: TextStyle(color: _muted, fontSize: 11.5),
      ),
    ],
  );
}
