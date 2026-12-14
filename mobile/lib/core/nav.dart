import 'package:flutter/foundation.dart';

/// Asks the customer shell to open one of its tabs (e.g. "try it in my room"
/// from a product page opens the design tab).
final shellTab = ValueNotifier<int?>(null);

const designTab = 2;
