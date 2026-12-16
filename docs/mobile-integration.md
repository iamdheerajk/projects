# Flutter integration with F5 Academy API v1

Use the deployed HTTPS Laravel origin. The mobile contract is in mobile-openapi.json beside openapi.json, which contains shared schemas. Learner routes invoke the same Laravel controllers, entitlement checks and database transactions as the web workspace. Android and iOS use existing verified Academy accounts. Registration, verification and recovery can be completed through the first-party website.

1. POST /api/v1/auth/tokens with email, password and device_name. On 201, store data.token in iOS Keychain or Android Keystore-backed secure storage. Tokens expire after 30 days. A freshly issued student device token has profile:read and learner:access. Devices with older read-only tokens must sign in again for learner actions.
2. Send Authorization: Bearer TOKEN and Accept: application/json to the API origin only. GET /api/v1/me identifies the account. GET or POST /api/v1/mobile/profile reads settings or updates the shared profile. DELETE /api/v1/auth/tokens/current logs out the device. Clear local credentials and private caches on logout or 401. A 403 can mean missing scope, role, verification or course entitlement; do not automatically retry it.
3. Use mobile/catalogue and mobile/catalogue/{slug} for discovery and the server-calculated action. Free enrollment uses POST mobile/catalogue/{slug}/enroll. mobile/library returns enrollments, current access and the resume lesson. Mobile/orders returns the owner’s purchase history. Native purchases remain gated on approved storefront policies and server-side Apple/Google verification; this release supplies no native checkout.
4. Fetch mobile/lessons/{lesson} and request its playback grant. For a local protected file, send the bearer token only to the trusted API origin. For an edge HLS URL, use the signed URL directly, including for variants/segments; never forward the API bearer to the edge. Refresh the grant after expiry. Keep signed URLs out of logs.
5. POST mobile/lessons/{lesson}/start with a UUID client_key. Save data.session_id and sequence. Send periodic and lifecycle updates to /progress with increasing sequence, position_seconds, bounded active_seconds and watched intervals in milliseconds. Handle accepted=false and closed=true by reloading current server progress. Completion comes from the API.
6. Use lesson quiz attempt routes for server-side grading and mobile/assignments/{assignment} for submission drafts, revision checking and evidence. Use multipart uploads for files. Project discovery, applications and team workspace use mobile/projects. Career content uses mobile/career/{view}. Certificates and notifications are available through mobile/certificates and mobile/panels/notifications. Mark read with POST mobile/notifications/{notification}/read. Use GET /api/v1/certificates/{serial} for public verification.
7. Read error.status, error.message and optional error.details. Handle 409 by refreshing state, 422 by presenting field feedback, and 429 by respecting Retry-After. Retain operation UUIDs for retryable writes. Use server pagination metadata.

## Flutter example

With package:http, pass the verified deployment origin as apiOrigin. obtainDeviceToken and readLibrary below use the same account across devices. Store the returned token in platform secure storage outside this example. Never embed provider credentials in the application.

```dart
import 'dart:convert';
import 'package:http/http.dart' as http;

Future<String> obtainDeviceToken(Uri apiOrigin, String email, String password,
    String deviceName) async {
  final response = await http.post(apiOrigin.resolve('/api/v1/auth/tokens'),
      headers: {'Accept': 'application/json', 'Content-Type': 'application/json'},
      body: jsonEncode({'email': email, 'password': password, 'device_name': deviceName}));
  if (response.statusCode != 201) throw StateError('Sign-in failed (${response.statusCode})');
  return jsonDecode(response.body)['data']['token'] as String;
}

Future<Map<String, dynamic>> readLibrary(Uri apiOrigin, String token) async {
  final response = await http.get(apiOrigin.resolve('/api/v1/mobile/library'),
      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'});
  if (response.statusCode != 200) throw StateError('Library request failed (${response.statusCode})');
  return jsonDecode(response.body)['data'] as Map<String, dynamic>;
}
```

The native client, secure-storage adapter, offline synchronization UX and store purchase integrations require device testing. This example was checked against the API shape; it has not been compiled with the Flutter SDK.
