import com.android.apksig.ApkVerifier;
import java.io.File;
import java.security.MessageDigest;
import java.security.cert.X509Certificate;
import java.util.HexFormat;
import java.util.List;
import java.util.Locale;

/**
 * Verifies the Android APK signature using the SDK's apksig library, not
 * apksigner CLI display text. We do not support signing-key rotation here.
 */
class VerifyApkSigning {
    private static String fingerprint(X509Certificate cert) throws Exception {
        return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256")
                .digest(cert.getEncoded()));
    }

    private static void requireExpected(String scheme, List<X509Certificate> certs,
                                        String expected) throws Exception {
        if (certs.size() != 1) {
            throw new IllegalStateException(scheme + ": expected exactly one signer; found "
                    + certs.size());
        }
        String actual = fingerprint(certs.get(0));
        if (!expected.equals(actual)) {
            throw new IllegalStateException(scheme + ": certificate fingerprint mismatch: " + actual);
        }
    }

    public static void main(String[] args) throws Exception {
        if (args.length != 2) {
            throw new IllegalArgumentException("Usage: VerifyApkSigning.java APK EXPECTED_SHA256");
        }
        String expected = args[1].replaceAll("[:\\s]", "").toLowerCase(Locale.ROOT);
        if (!expected.matches("[a-f0-9]{64}")) {
            throw new IllegalArgumentException("Expected certificate must be a SHA-256 fingerprint.");
        }
        File apk = new File(args[0]);
        if (!apk.isFile() || apk.length() == 0) {
            throw new IllegalArgumentException("APK is missing or empty: " + apk);
        }
        ApkVerifier.Result result = new ApkVerifier.Builder(apk).build().verify();
        if (!result.isVerified()) {
            throw new IllegalStateException("APK signature did not verify: " + result.getErrors());
        }
        if (result.isVerifiedUsingV31Scheme()
                || (result.getSigningCertificateLineage() != null
                    && result.getSigningCertificateLineage().size() > 1)) {
            throw new IllegalStateException("Signing-key rotation is not approved for this release.");
        }
        requireExpected("APK", result.getSignerCertificates(), expected);
        if (result.isVerifiedUsingV1Scheme()) {
            requireExpected("v1", result.getV1SchemeSigners().stream()
                    .map(signer -> signer.getCertificate()).toList(), expected);
        }
        if (result.isVerifiedUsingV2Scheme()) {
            requireExpected("v2", result.getV2SchemeSigners().stream()
                    .map(signer -> signer.getCertificate()).toList(), expected);
        }
        if (result.isVerifiedUsingV3Scheme()) {
            requireExpected("v3", result.getV3SchemeSigners().stream()
                    .map(signer -> signer.getCertificate()).toList(), expected);
        }
        System.out.println("APK verified; exactly one approved signing certificate SHA-256: " + expected);
    }
}
