import 'result_models.dart';

Set<String> publishedPrizeNumbers(RewardResultGame draw, String slug) {
  final digits = rewardDefinitions[slug]!.digits;
  final pattern = RegExp('^[0-9]{$digits}\$');
  return draw
      .displayNumbers(slug, fillMissing: false)
      .where(pattern.hasMatch)
      .toSet();
}

({List<String> matches, bool isComplete}) checkPublishedTicket(
  RewardResultGame draw,
  String ticket,
) {
  final matches = <String>[];
  var isComplete = true;
  for (final slug in rewardOrder) {
    final prizeNumbers = publishedPrizeNumbers(draw, slug);
    if (prizeNumbers.length != rewardDefinitions[slug]!.count) {
      isComplete = false;
    }
    final candidate = switch (slug) {
      'reward_three_digit_1' => ticket.substring(0, 3),
      'reward_three_digit_2' => ticket.substring(3),
      'reward_two_digit' => ticket.substring(4),
      _ => ticket,
    };
    if (prizeNumbers.contains(candidate)) matches.add(slug);
  }
  return (matches: matches, isComplete: isComplete);
}
