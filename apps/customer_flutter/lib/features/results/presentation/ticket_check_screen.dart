import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

import '../../../core/i18n/customer_localizations.dart';
import '../../../shared/widgets/customer_gradient_button.dart';
import '../data/published_draw_tools.dart';
import '../data/result_models.dart';
import 'published_draw_page.dart';

class TicketCheckScreen extends StatelessWidget {
  const TicketCheckScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PublishedDrawPage(
      path: '/result/check',
      title: l10n.customerRouteTitle('result_check'),
      intro: l10n.ticketCheckIntro,
      mascot: 'results',
      builder: (context, draws) => _TicketCheckForm(draws: draws),
    );
  }
}

class _TicketCheckForm extends StatefulWidget {
  const _TicketCheckForm({required this.draws});

  final List<RewardResultGame> draws;

  @override
  State<_TicketCheckForm> createState() => _TicketCheckFormState();
}

class _TicketCheckFormState extends State<_TicketCheckForm> {
  final _form = GlobalKey<FormState>();
  final _number = TextEditingController();
  String? _selectedId;
  ({String drawId, String ticket})? _checked;

  static final _sixDigits = RegExp(r'^[0-9]{6}$');
  static final _thaiDigit = RegExp(r'[๐-๙]');

  @override
  void dispose() {
    _number.dispose();
    super.dispose();
  }

  void _check(RewardResultGame selected) {
    if (!_form.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => _checked = (drawId: selected.id, ticket: _number.text));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final l10n = context.l10n;
    final selected = widget.draws.firstWhere(
      (draw) => draw.id == _selectedId,
      orElse: () => widget.draws.first,
    );
    final checked = _checked;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        PublishedDrawCard(
          child: Form(
            key: _form,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  l10n.ticketCheckFormTitle,
                  style: theme.textTheme.titleMedium,
                ),
                const SizedBox(height: 14),
                DropdownButtonFormField<String>(
                  key: ValueKey('ticket-check-draw-${selected.id}'),
                  initialValue: selected.id,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: l10n.ticketCheckDrawLabel,
                  ),
                  items: [
                    for (final draw in widget.draws)
                      DropdownMenuItem(
                        value: draw.id,
                        child: Text(
                          publishedDrawDateLabel(context, draw),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                  ],
                  onChanged: (id) => setState(() {
                    _selectedId = id;
                    _checked = null;
                  }),
                ),
                const SizedBox(height: 14),
                TextFormField(
                  key: const ValueKey('ticket-check-number'),
                  controller: _number,
                  keyboardType: TextInputType.number,
                  textInputAction: TextInputAction.done,
                  decoration: InputDecoration(
                    labelText: l10n.ticketCheckNumberLabel,
                    hintText: '000000',
                  ),
                  style: theme.textTheme.titleMedium?.copyWith(
                    letterSpacing: 4,
                  ),
                  inputFormatters: [
                    TextInputFormatter.withFunction(
                      (_, value) => value.copyWith(
                        text: value.text.replaceAllMapped(
                          _thaiDigit,
                          (match) =>
                              (match[0]!.codeUnitAt(0) - 0x0e50).toString(),
                        ),
                      ),
                    ),
                    FilteringTextInputFormatter.digitsOnly,
                  ],
                  validator: (value) => _sixDigits.hasMatch(value ?? '')
                      ? null
                      : l10n.ticketCheckInvalid,
                  onChanged: (_) {
                    if (_checked != null) setState(() => _checked = null);
                  },
                  onFieldSubmitted: (_) => _check(selected),
                ),
                const SizedBox(height: 14),
                CustomerGradientButton.text(
                  label: l10n.ticketCheckSubmit,
                  onPressed: () => _check(selected),
                ),
              ],
            ),
          ),
        ),
        if (checked != null && checked.drawId == selected.id) ...[
          const SizedBox(height: 12),
          _TicketCheckOutcome(draw: selected, ticket: checked.ticket),
        ],
      ],
    );
  }
}

class _TicketCheckOutcome extends StatelessWidget {
  const _TicketCheckOutcome({required this.draw, required this.ticket});

  final RewardResultGame draw;
  final String ticket;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final theme = Theme.of(context);
    final result = checkPublishedTicket(draw, ticket);
    final title = result.matches.isNotEmpty
        ? l10n.ticketCheckWon
        : result.isComplete
        ? l10n.ticketCheckNotWon
        : l10n.ticketCheckPending;
    return PublishedDrawCard(
      key: const ValueKey('ticket-check-outcome'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            liveRegion: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: theme.textTheme.titleMedium),
                const SizedBox(height: 4),
                Text('$ticket · ${publishedDrawDateLabel(context, draw)}'),
                for (final prize in result.matches)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text(
                      l10n.resultRewardTitle(prize),
                      style: theme.textTheme.titleSmall,
                    ),
                  ),
                if (!result.isComplete) ...[
                  const SizedBox(height: 8),
                  Text(l10n.ticketCheckIncomplete),
                ],
              ],
            ),
          ),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: () => context.push(
                Uri(
                  path: '/results/full',
                  queryParameters: {'game_id': draw.id},
                ).toString(),
              ),
              child: Text(l10n.resultFullTitle),
            ),
          ),
        ],
      ),
    );
  }
}
