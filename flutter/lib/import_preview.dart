/// Parse only the verified, non-mutating server preview. An unclear
/// response is never treated as an empty/valid import confirmation.
typedef ParticipantImportPreview = ({
  List<Map<String, dynamic>> rows,
  List<int> nomorBaris,
  List<String> galatBaris,
});

ParticipantImportPreview? parseParticipantImportPreview(
  dynamic response, {
  int? expectedTripId,
}) {
  if (response is! Map || response['data'] is! Map) return null;
  final data = response['data'] as Map;
  if (expectedTripId != null && data['trip_id'] != expectedTripId) return null;
  final source = data['rows'];
  if (source is! List || source.length > 1000) return null;
  final rows = <Map<String, dynamic>>[];
  final lineNumbers = <int>[];
  final errors = <String>[];
  final seenLines = <int>{};
  for (final item in source) {
    if (item is! Map) return null;
    final line = item['line'];
    final rowErrors = item['errors'];
    if (line is! int ||
        line < 1 ||
        line > 1048576 ||
        !seenLines.add(line) ||
        rowErrors is! List ||
        rowErrors.any((value) => value is! String)) {
      return null;
    }
    if (rowErrors.isNotEmpty) {
      errors.add('Baris $line: ${rowErrors.join(', ')}');
      continue;
    }
    final name = item['name'];
    final wa = item['whatsapp'];
    final pax = item['pax'];
    final meeting = item['meeting_point'];
    final lead = item['lead_source'];
    if (name is! String ||
        name.trim().isEmpty ||
        name.length > 150 ||
        wa is! String ||
        wa.length < 9 ||
        wa.length > 20 ||
        pax is! int ||
        pax < 1 ||
        pax > 100 ||
        (meeting != null && (meeting is! String || meeting.length > 255)) ||
        lead is! String ||
        lead.length > 50) {
      return null;
    }
    // Only known columns; never send client-supplied amount/roles.
    rows.add({
      'name': name,
      'whatsapp': wa,
      'pax': pax,
      'meeting_point': meeting,
      'lead_source': lead,
    });
    lineNumbers.add(line);
  }
  if ((data.containsKey('valid') && data['valid'] != rows.length) ||
      (data.containsKey('invalid') && data['invalid'] != errors.length))
    return null;
  return (rows: rows, nomorBaris: lineNumbers, galatBaris: errors);
}
