import '../../widgets/product_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../data/offline/network.dart';
import '../../data/offline/outbox.dart';
import '../../data/offline/sync.dart';
import '../../data/session.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../../widgets/offline_banner.dart' show kPendingPath;
import 'receipt_media.dart';
import 'receive_api.dart';
import 'receive_data.dart';
import 'receive_offline.dart';
import 'widgets/receive_widgets.dart';
import '../../widgets/supplier_text.dart';

/// Bề ngang cột ảnh của hai bảng trên tablet: nút 48, nửa khoảng cách cột và lề bảng.
const double _mediaColumn = 48 + 8 + 16;

/// Chữ cam đậm "Thiếu 20 kg so với phiếu", "Dư 5 bịch so với phiếu" (#9A3412, cùng màu chữ nhãn cam).
Color get _offText => AppColors.orangeText;

String _checkHint(int videoMaxMb) =>
    'Tích Đủ khi nhận đúng số trên phiếu. Dòng thiếu thì nhập số thực nhận, hàng không về thì nhập 0. '
    'Nhận nhiều hơn phiếu thì nhập đúng số đếm được: '
    'kho tăng theo số trên phiếu, phần dư thương lái lập phiếu riêng. '
    'Giá bán không bắt buộc, để trống thì lúc bán nhập giá tay. Ảnh, video và ghi chú không bắt buộc, video tối đa $videoMaxMb MB. '
    'Ghi chú gửi về cho thương lái.';

/// C02 Kiểm và nhận hàng (`/nhan-hang/:id`). Phiếu đã nhận thì hiện chỉ xem; phiếu đã nhận trên
/// máy lúc mất mạng (chờ gửi) thì hiện lần nhận đó.
///
/// Phiếu lấy từ [receiptDetailProvider] (`GET /receipts/{id}`, mất mạng thì bản chụp trên máy);
/// số đã kiểm giữ trong [receiptChecksProvider] để hộp xác nhận C03 dùng và để quay lại màn vẫn
/// còn. Ảnh, video cần mạng: phiếu đã nhận mà thương lái chưa hoàn tất thì vẫn thêm được sau.
class ReceiptCheckScreen extends ConsumerStatefulWidget {
  const ReceiptCheckScreen({super.key, required this.id});

  /// Id phiếu trên đường dẫn.
  final String id;

  @override
  ConsumerState<ReceiptCheckScreen> createState() => _ReceiptCheckScreenState();
}

class _ReceiptCheckScreenState extends ConsumerState<ReceiptCheckScreen> {
  late final int? _id = int.tryParse(widget.id);

  /// Bản kiểm đang hiện. Giữ lại để màn không nháy sang chỉ xem trong nhịp đóng lại sau khi
  /// nhận hàng xong (lúc đó bản kiểm đã bỏ mà phiếu trên màn còn là bản chờ nhận).
  ReceiptCheck? _last;

  /// Ô nhập theo id dòng.
  final _received = <int, TextEditingController>{};
  final _prices = <int, TextEditingController>{};
  final _notes = <int, TextEditingController>{};

  /// Ô ghi chú của vựa cho cả phiếu.
  final _wholeNote = TextEditingController();

  @override
  void initState() {
    super.initState();
    final id = _id;
    if (id == null) return;
    // Số đổi từ nơi khác (tích Đủ, bản mới của máy chủ) thì cập nhật chữ trong ô nhập.
    ref.listenManual(
      receiptChecksProvider.select((checks) => checks[id]),
      (_, check) => _syncControllers(check),
      fireImmediately: true,
    );
  }

  @override
  void dispose() {
    for (final c in [
      ..._received.values,
      ..._prices.values,
      ..._notes.values,
      _wholeNote,
    ]) {
      c.dispose();
    }
    super.dispose();
  }

  ReceiptChecksNotifier get _checks => ref.read(receiptChecksProvider.notifier);

  Future<void> _load() async {
    final id = _id;
    if (id != null) await ref.read(receiptDetailProvider(id).notifier).load();
  }

  static String _priceText(LineCheck l) =>
      l.price == null || l.price! <= 0 ? '' : number(l.price!);

  TextEditingController _receivedOf(LineCheck l) => _received.putIfAbsent(
    l.line.id,
    () => TextEditingController(text: qtyInput(l.received)),
  );

  TextEditingController _priceOf(LineCheck l) => _prices.putIfAbsent(
    l.line.id,
    () => TextEditingController(text: _priceText(l)),
  );

  TextEditingController _noteOf(LineCheck l) =>
      _notes.putIfAbsent(l.line.id, () => TextEditingController(text: l.note));

  /// Tạo ô nhập cho dòng mới và cập nhật chữ khi số đổi từ nơi khác (tích Đủ, máy chủ).
  void _syncControllers(ReceiptCheck? c) {
    if (c == null) return;
    if (_wholeNote.text != c.note) _wholeNote.text = c.note;
    for (final l in c.lines) {
      final rec = _receivedOf(l);
      if (parseQtyInput(rec.text) != l.received) {
        rec.text = qtyInput(l.received);
      }
      final price = _priceOf(l);
      if (parseMoney(price.text) != (l.price ?? 0)) {
        price.text = _priceText(l);
      }
      final note = _noteOf(l);
      if (note.text != l.note) note.text = l.note;
    }
  }

  void _toggleFull(ReceiptCheck c, LineCheck l, bool full) => _checks
      .setReceived(c.receipt.id, l.line.id, full ? l.line.expectedQty : null);

  void _onReceived(ReceiptCheck c, LineCheck l, String text) =>
      _checks.setReceived(c.receipt.id, l.line.id, parseQtyInput(text));

  void _onPrice(ReceiptCheck c, LineCheck l, String text) {
    final p = parseMoney(text);
    _checks.setPrice(c.receipt.id, l.line.id, p > 0 ? p : null);
  }

  /// Ô ghi chú của vựa cho một dòng, luôn hiện: hàng đủ cũng có khi cần dặn thương lái.
  Widget _noteField(ReceiptCheck c, LineCheck l, {bool inTable = false}) =>
      LineNoteField(
        key: ValueKey('line-note-${l.line.id}'),
        controller: _noteOf(l),
        inTable: inTable,
        onChanged: (t) => _checks.setNote(c.receipt.id, l.line.id, t),
      );

  /// Ô ghi chú của vựa cho cả phiếu, nằm dưới các dòng hàng. Không bắt buộc.
  Widget _wholeNoteField(ReceiptCheck c) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      const FieldLabel('Ghi chú phiếu nhập'),
      NoteField(
        key: const Key('receive-note'),
        controller: _wholeNote,
        hint: 'Giờ xe tới, không bắt buộc',
        onChanged: (t) => _checks.setReceiptNote(c.receipt.id, t),
      ),
    ],
  );

  /// Ảnh, video của một dòng: tải lên ngay nên cần mạng.
  void _media(Receipt r, ReceiptLine line) {
    if (!ref.read(networkProvider)) {
      showToast(
        context,
        'Mất mạng: ảnh, video thêm khi có mạng lại, kể cả sau khi đã nhận hàng.',
      );
      return;
    }
    showLineMediaSheet(context, r, line);
  }

  /// Ghi chú đầu màn kiểm hàng: phiếu lấy từ bản trên máy lúc mất mạng, hoặc lần nhận trước
  /// trên máy bị máy chủ từ chối.
  Widget? _topNote(DateTime? cachedAt, OutboxOp? failed) {
    if (failed != null) {
      return Callout(
        'Lần nhận lúc ${time(failed.createdAt)} trên máy này không được máy chủ nhận: '
        '${failed.errorMessage ?? 'phiếu đã đổi'} Kiểm lại theo phiếu dưới đây rồi cập nhật, '
        'lần nhận mới thay lần cũ.',
        tone: CalloutTone.warn,
      );
    }
    if (cachedAt != null) {
      return Callout(
        'Mất mạng: phiếu lấy từ bản giữ trên máy lúc ${time(cachedAt)} ${dayMonth(cachedAt)}. '
        'Vẫn kiểm và nhận được: hàng bán được ngay, có mạng app tự gửi. Ảnh, video thêm khi có mạng.',
        tone: CalloutTone.warn,
      );
    }
    return null;
  }

  /// Ghi chú của thương lái cho cả phiếu, hiện đầu màn; `null` khi thương lái không ghi.
  Widget? _receiptNote(Receipt r) {
    final note = r.note?.trim();
    if (note == null || note.isEmpty) return null;
    return Callout(
      'Ghi chú của thương lái cho cả phiếu: $note',
      tone: CalloutTone.info,
    );
  }

  /// Ghi chú cho cả phiếu ghi lúc nhận hàng, hiện khi xem lại phiếu; `null` khi không ghi.
  /// Không nói "của vựa": phiếu thương lái nhận thay thì ghi chú này của thương lái.
  Widget? _receiveNote(String? text) {
    final note = text?.trim();
    if (note == null || note.isEmpty) return null;
    return Callout('Ghi chú lúc nhận hàng: $note', tone: CalloutTone.info);
  }

  /// Ghi chú của một dòng, mỗi ghi chú một dòng chữ: của thương lái (nhập lúc tạo phiếu) rồi
  /// của vựa (ghi lúc nhận hàng). Hai ghi chú lưu riêng nên có cả hai thì hiện cả hai;
  /// dòng nhận dư có thêm một dòng nói phần dư đang ở đâu. `null` khi không có gì để ghi.
  Widget? _lineNotes(ReceiptLine l) {
    final rows = [
      for (final (label, text) in [
        ('Ghi chú của thương lái: ', l.note?.trim()),
        ('Ghi chú của vựa: ', l.stallNote?.trim()),
        ('Phần dư: ', _overStateText(l)),
      ])
        if (text != null && text.isNotEmpty)
          Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: label,
                  style: AppText.s(13, w: AppText.semibold, lh: 19),
                ),
                TextSpan(text: text, style: AppText.s(13, lh: 19)),
              ],
            ),
          ),
    ];
    if (rows.isEmpty) return null;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (var i = 0; i < rows.length; i++) ...[
          if (i > 0) const SizedBox(height: 4),
          rows[i],
        ],
      ],
    );
  }

  void _submit(ReceiptCheck c) {
    final pending = c.pending;
    if (pending.isNotEmpty) {
      showToast(
        context,
        'Còn ${pending.map((l) => l.line.label).join(', ')} chưa kiểm. Tích Đủ hoặc nhập số thực nhận.',
        tone: ToastTone.warn,
      );
      return;
    }
    context.push('/nhan-hang/${c.receipt.id}/xac-nhan');
  }

  @override
  Widget build(BuildContext context) {
    final tablet = isTablet(context);
    void back() => goBack(context, '/nhan-hang');
    final tabletActions = [
      TabletBackButton(onPressed: back),
      const SizedBox(width: 10),
      const ShiftChip(),
      const SizedBox(width: 10),
      const StaffChip(),
    ];
    final id = _id;
    final detail = id == null
        ? const ReceiptDetailState()
        : ref.watch(receiptDetailProvider(id));
    final r = detail.receipt;
    if (id != null) {
      // Phiếu đổi trên máy chủ (hộp xác nhận gặp lỗi 409, tệp tải lên bị từ chối): tải lại.
      // Nghe ở màn chứ không ở provider: màn đóng rồi thì thôi, không tải lại rồi tạo lại
      // bản kiểm của phiếu vừa nhận xong.
      ref.listen(receiptsRevisionProvider, (_, _) => _load());
      // Gửi bù xong (có khi chính lần nhận phiếu này): lấy phiếu sau khi nhận của máy chủ.
      ref.listen(syncRevisionProvider, (_, _) => _load());
    }

    if (id == null || r == null) {
      final Widget body;
      if (id == null) {
        body = const EmptyState(
          icon: AppIcons.truck,
          title: 'Không tìm thấy phiếu',
          message: 'Phiếu này không có trong danh sách phiếu nhập của vựa.',
        );
      } else if (detail.error case final error?) {
        body = LoadErrorView(error: error, onRetry: _load);
      } else {
        body = ListView(
          padding: EdgeInsets.fromLTRB(
            tablet ? 20 : 16,
            14,
            tablet ? 20 : 16,
            16,
          ),
          children: [
            for (var i = 0; i < 5; i++) ...[
              if (i > 0) const SizedBox(height: 10),
              const SkeletonListCard(),
            ],
          ],
        );
      }
      return AppPage(
        tab: NavTab.receive,
        title: 'Phiếu nhập hàng',
        onBack: back,
        tabletActions: tabletActions,
        background: tablet ? AppColors.bg : AppColors.surface,
        body: body,
      );
    }

    // Lần nhận phiếu này còn nằm trên máy: chờ gửi thì hiện lần nhận đó; máy chủ từ chối thì
    // cho kiểm lại để thay. Lần nhận vừa gửi xong mà phiếu trên màn còn là bản chờ nhận (chưa
    // tải lại được) thì cũng hiện lần nhận đó: kiểm rồi nhận lần nữa thì máy chủ từ chối, lúc
    // mất mạng còn sinh thêm một lô nữa trên máy.
    final op = ref.watch(
      outboxProvider.select((ops) {
        final mine = ops.where((o) => o.receiptId == id);
        return mine.where((o) => o.isOpen).firstOrNull ??
            (r.state == ReceiptState.needsReceive
                ? mine.where((o) => !o.isOpen).lastOrNull
                : null);
      }),
    );
    if (op != null && op.status != OutboxStatus.failed) {
      return _queued(r, op, tablet, back, tabletActions);
    }
    final current = ref.watch(
      receiptChecksProvider.select((checks) => checks[id]),
    );
    if (current != null) _last = current;
    final c = r.state == ReceiptState.needsReceive ? current ?? _last : null;
    if (c == null) return _readOnly(r, tablet, back, tabletActions);
    final top = [?_topNote(detail.cachedAt, op), ?_receiptNote(r)];
    return AppPage(
      tab: NavTab.receive,
      title: 'Nhận hàng ${r.code}',
      subtitle: tablet
          ? 'Kiểm từng dòng rồi cập nhật một lần. Tồn kho tăng ngay khi cập nhật.'
          : 'Kiểm từng dòng rồi cập nhật một lần',
      onBack: back,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: tabletActions,
      phoneBottom: _PhoneSubmitBar(check: c, onSubmit: () => _submit(c)),
      body: tablet ? _tabletBody(c, top) : _phoneBody(c, top),
    );
  }

  // ---------------------------------------------------------------- Đã nhận trên máy

  /// Phiếu đã nhận trên máy lúc mất mạng, lần nhận còn chờ gửi: không kiểm lại ở đây.
  Widget _queued(
    Receipt r,
    OutboxOp op,
    bool tablet,
    VoidCallback back,
    List<Widget> tabletActions,
  ) {
    final button = AppButton(
      label: 'Xem chờ gửi',
      variant: ButtonVariant.secondary,
      height: tablet ? 52 : 48,
      onPressed: () => context.push(kPendingPath),
    );
    return AppPage(
      tab: NavTab.receive,
      title: 'Phiếu ${r.code}',
      subtitle: op.isOpen
          ? 'Đã nhận trên máy, chờ gửi'
          : 'Đã nhận, đã gửi lên máy chủ',
      onBack: back,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: tabletActions,
      phoneBottom: tablet ? null : PhoneActionBar(children: [button]),
      body: ListView(
        padding: EdgeInsets.fromLTRB(
          tablet ? 20 : 16,
          14,
          tablet ? 20 : 16,
          16,
        ),
        children: [
          Callout(
            op.isOpen
                ? 'Vựa đã nhận phiếu này trên máy lúc ${time(op.createdAt)} ${dayMonth(op.createdAt)}, lúc mất mạng. '
                      'Hàng đã bán được; có mạng app tự gửi lần nhận lên máy chủ.'
                : 'Vựa đã nhận phiếu này lúc ${time(op.createdAt)} ${dayMonth(op.createdAt)} và lần nhận đã gửi lên máy chủ. '
                      'Có mạng thì màn này tải lại phiếu sau khi nhận.',
            tone: CalloutTone.warn,
          ),
          const SizedBox(height: 12),
          for (final note in [
            ?_receiptNote(r),
            ?_receiveNote(op.info.strOrNull('note')),
          ]) ...[note, const SizedBox(height: 12)],
          AppCard(
            padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
            child: Text(receiptLinesText(op), style: AppText.s(15, lh: 22)),
          ),
          if (tablet) ...[
            const SizedBox(height: 14),
            Align(alignment: Alignment.centerRight, child: button),
          ],
        ],
      ),
    );
  }

  // ---------------------------------------------------------------- Chỉ xem

  Widget _readOnly(
    Receipt r,
    bool tablet,
    VoidCallback back,
    List<Widget> tabletActions,
  ) {
    final baoButton = switch (r.state) {
      ReceiptState.needsBaoPrice => AppButton(
        label: 'Về giá cho lái',
        icon: AppIcons.edit,
        height: tablet ? 52 : 48,
        onPressed: () => context.push('/nhan-hang/${r.id}/gia-bao'),
      ),
      ReceiptState.done when r.isPricing => AppButton(
        label: 'Sửa giá cho lái',
        icon: AppIcons.edit,
        variant: ButtonVariant.secondary,
        height: tablet ? 52 : 48,
        onPressed: () => context.push('/nhan-hang/${r.id}/gia-bao'),
      ),
      _ => null,
    };
    final note = _readOnlyNote(r);
    final notes = [?_receiptNote(r), ?_receiveNote(r.receiveNote)];
    final Widget body;
    if (tablet) {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Expanded(
            child: RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
                children: [
                  for (final n in notes) ...[n, const SizedBox(height: 14)],
                  _tabletReadOnlyTable(r),
                  const SizedBox(height: 14),
                  note,
                ],
              ),
            ),
          ),
          if (baoButton != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
              child: Align(alignment: Alignment.centerRight, child: baoButton),
            ),
        ],
      );
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
          children: [
            for (final n in notes) ...[n, const SizedBox(height: 12)],
            for (var i = 0; i < r.lines.length; i++) ...[
              if (i > 0) const SizedBox(height: 10),
              _phoneReadOnlyCard(r, r.lines[i]),
            ],
            const SizedBox(height: 14),
            note,
          ],
        ),
      );
    }
    return AppPage(
      tab: NavTab.receive,
      title: 'Phiếu ${r.code}',
      subtitle: receiptSummaryLine(
        r,
        shiftDate: ref.watch(sessionProvider.select((s) => s.shiftDate)),
      ),
      onBack: back,
      background: tablet ? AppColors.bg : AppColors.surface,
      tabletActions: tabletActions,
      phoneBottom: baoButton == null
          ? null
          : PhoneActionBar(children: [baoButton]),
      body: body,
    );
  }

  Widget _phoneReadOnlyCard(Receipt r, ReceiptLine l) {
    Widget kv(String label, String? value) => Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.s(12, c: AppColors.textSecondary, lh: 16),
          ),
          const SizedBox(height: 2),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              value ?? 'Chưa có',
              style: value == null
                  ? AppText.s(14, c: AppColors.textSecondary, lh: 21)
                  : AppText.s(15, w: AppText.semibold, lh: 21),
            ),
          ),
        ],
      ),
    );
    final sale = l.defaultSalePrice;
    final bao = l.baoPrice;
    return AppCard(
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _phoneNameBlock(l, tag: _lineStatusTag(l)),
          const SizedBox(height: 10),
          const HDivider(),
          const SizedBox(height: 10),
          Row(
            children: [
              kv('Thực nhận', '${qty(l.receivedQty ?? 0)} ${l.unit}'),
              const SizedBox(width: 8),
              kv('Giá bán', sale == null ? null : money(sale)),
              const SizedBox(width: 8),
              kv('Giá cho lái', bao == null ? null : money(bao)),
              // Thương lái chưa hoàn tất phiếu thì còn thêm ảnh, video được.
              if (r.isPricing) ...[
                const SizedBox(width: 8),
                MediaSquareButton(
                  label: mediaShortText(l.media),
                  onTap: () => _media(r, l),
                ),
              ],
            ],
          ),
          if (!r.isPricing && l.media.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              'Ảnh, video: ${_mediaText(l.media)}',
              style: AppText.s(12.5, c: AppColors.textSecondary, lh: 18),
            ),
          ],
          if (_lineNotes(l) case final notes?) ...[
            const SizedBox(height: 10),
            notes,
          ],
        ],
      ),
    );
  }

  /// Cùng khung với bảng kiểm hàng ([_tabletTable]): mọi cột canh trái, trải hết bề ngang.
  Widget _tabletReadOnlyTable(Receipt r) {
    Widget price(ReceiptLine l, int? value) => value == null
        ? const TwoLineCell('Chưa có', muted: true)
        : TwoLineCell(money(value), sub: 'một ${l.unit}');
    return FlexTable(
      gap: 16,
      edge: 16,
      columns: const [
        TableCol('Sản phẩm', flex: 26),
        TableCol('Trên phiếu', flex: 13),
        TableCol('Thực nhận', flex: 13),
        TableCol('Giá bán', flex: 14),
        TableCol('Giá cho lái', flex: 14),
        TableCol('Tình trạng', flex: 18),
        TableCol('Ảnh', width: _mediaColumn),
      ],
      rows: [
        for (final l in r.lines)
          FlexTableRow(
            minHeight: 73,
            below: _belowName(_lineNotes(l)),
            cells: [
              _nameBlock(l, l.packaging.label),
              _amountCell(l, l.expectedQty),
              _amountCell(l, l.receivedQty ?? 0),
              price(l, l.defaultSalePrice),
              price(l, l.baoPrice),
              _lineStatusTag(l),
              // Thương lái chưa hoàn tất phiếu thì còn thêm ảnh, video được.
              if (r.isPricing)
                MediaSquareButton(
                  label: mediaShortText(l.media),
                  onTap: () => _media(r, l),
                )
              else
                Text(
                  l.media.isEmpty ? '–' : mediaShortText(l.media),
                  style: AppText.s(14, c: AppColors.textSecondary, lh: 21),
                ),
            ],
          ),
      ],
    );
  }

  /// "12 thùng", dưới là "120 kg".
  Widget _amountCell(ReceiptLine l, double n) =>
      TwoLineCell('${qty(n)} ${l.unit}', sub: l.inBaseUnit(n));

  /// Phần trải dưới một dòng của bảng, thẳng hàng với tên sản phẩm (sau ảnh 40 và khoảng cách 12).
  Widget? _belowName(Widget? child) => child == null
      ? null
      : Padding(padding: const EdgeInsets.only(left: 52), child: child);

  Widget _lineStatusTag(ReceiptLine l) {
    if (l.receivedQty == null) {
      return const StatusTag('Chưa nhận', tone: TagTone.neutral);
    }
    if (l.receivedQty == 0) {
      return const StatusTag('Không về', tone: TagTone.orange);
    }
    if (l.isShort) {
      return StatusTag(
        'Thiếu ${qty(l.shortage)} ${l.unit}',
        tone: TagTone.orange,
      );
    }
    return l.isOver
        ? StatusTag(
            'Dư ${qty(l.overQty)} ${l.unit}',
            tone: l.overState == 'pending' ? TagTone.orange : TagTone.neutral,
          )
        : const StatusTag('Đủ');
  }

  Widget _readOnlyNote(Receipt r) {
    final shortNote = r.isShort ? ' Phần thiếu chờ thương lái xác nhận.' : '';
    switch (r.state) {
      case ReceiptState.needsBaoPrice:
        final due = r.baoPriceDueAt;
        return Callout(
          'Vựa đã cập nhật nhận hàng, không sửa lại số nhận được. '
          'Còn ${r.baoMissingCount} dòng chưa có giá cho lái'
          '${due == null ? '' : ', hạn hết ngày ${date(due)}'}.$shortNote',
          tone: r.baoPriceOverdue ? CalloutTone.danger : CalloutTone.warn,
        );
      case ReceiptState.done when !r.isCompleted:
        return Callout(
          'Vựa đã nhận hàng và nhập đủ giá cho lái. Giá cho lái còn sửa được tới khi thương lái hoàn tất phiếu.$shortNote',
        );
      case ReceiptState.cancelled:
        return const Callout(
          'Thương lái đã hủy phiếu này.',
          tone: CalloutTone.warn,
        );
      default:
        return const Callout(
          'Phiếu đã hoàn tất: vựa đã nhận hàng và thương lái đã chốt giá cho lái. Không sửa được số trên phiếu.',
        );
    }
  }

  // ---------------------------------------------------------------- Điện thoại

  /// [top] là các ghi chú đầu màn: cảnh báo mất mạng hay lần nhận bị từ chối, rồi ghi chú của
  /// thương lái cho cả phiếu.
  Widget _phoneBody(ReceiptCheck c, List<Widget> top) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      children: [
        for (final note in top) ...[note, const SizedBox(height: 12)],
        for (var i = 0; i < c.lines.length; i++) ...[
          if (i > 0) const SizedBox(height: 10),
          _phoneLineCard(c, c.lines[i]),
        ],
        const SizedBox(height: 14),
        _wholeNoteField(c),
        const SizedBox(height: 14),
        Callout(_checkHint(ref.watch(videoMaxMbProvider))),
      ],
    );
  }

  /// Thẻ kiểm một dòng:
  /// [ảnh] tên, nhà cung cấp, "Phiếu 12 thùng × 10 kg = 120 kg"      [máy ảnh]
  /// [Thực nhận: 12 thùng | Đủ]  [Giá bán một thùng: 250.000 đ]
  /// [Ghi chú ...]
  Widget _phoneLineCard(ReceiptCheck c, LineCheck l) {
    return AppCard(
      attention: l.isOff,
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: _phoneNameBlock(l.line)),
              const SizedBox(width: 8),
              MediaSquareButton(
                label: mediaShortText(l.media),
                busy: l.uploading > 0,
                onTap: () => _media(c.receipt, l.line),
              ),
            ],
          ),
          if (_lineNotes(l.line) case final notes?) ...[
            const SizedBox(height: 8),
            notes,
          ],
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                flex: 158,
                child: CompactNumberField(
                  controller: _receivedOf(l),
                  height: 54,
                  label: 'Thực nhận',
                  hint: 'Nhập',
                  suffix: l.line.unit,
                  warn: l.isOff,
                  decimal: true,
                  onChanged: (t) => _onReceived(c, l, t),
                  trailing: FullSegment(
                    value: l.isFull,
                    onChanged: (v) => _toggleFull(c, l, v),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                flex: 142,
                child: CompactNumberField(
                  controller: _priceOf(l),
                  height: 54,
                  label: 'Giá bán một ${l.line.unit}',
                  hint: 'Nhập giá',
                  suffix: 'đ',
                  inputFormatters: [MoneyInputFormatter()],
                  onChanged: (t) => _onPrice(c, l, t),
                ),
              ),
            ],
          ),
          if (l.isOff) ...[const SizedBox(height: 8), _offNote(l)],
          const SizedBox(height: 8),
          _noteField(c, l),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------- Tablet

  Widget _tabletBody(ReceiptCheck c, List<Widget> top) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 14, 20, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final note in top) ...[note, const SizedBox(height: 14)],
                _tabletTable(c),
                const SizedBox(height: 14),
                _wholeNoteField(c),
                const SizedBox(height: 14),
                Callout(_checkHint(ref.watch(videoMaxMbProvider))),
              ],
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
          child: Row(
            children: [
              Expanded(child: _summaryText(c, tablet: true)),
              const SizedBox(width: 16),
              AppButton(
                label: 'Cập nhật đã nhận hàng',
                icon: AppIcons.check,
                height: 52,
                onPressed: () => _submit(c),
              ),
            ],
          ),
        ),
      ],
    );
  }

  /// Phần trải dưới một dòng của bảng kiểm: ghi chú của thương lái cho dòng, rồi câu thiếu, dư.
  Widget? _tabletCheckBelow(LineCheck l) {
    final notes = _lineNotes(l.line);
    if (notes == null && !l.isOff) return null;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        ?notes,
        if (notes != null && l.isOff) const SizedBox(height: 4),
        if (l.isOff) _offNote(l),
      ],
    );
  }

  /// Bảng kiểm trên tablet: mỗi dòng một hàng ô cao bằng nhau, ô nào cũng lấp hết cột của nó nên
  /// bảng trải đều từ mép trái sang mép phải ở mọi cỡ iPad.
  Widget _tabletTable(ReceiptCheck c) {
    return FlexTable(
      gap: 16,
      edge: 16,
      columns: const [
        TableCol('Sản phẩm', flex: 25),
        TableCol('Trên phiếu', flex: 12),
        TableCol('Thực nhận', flex: 23),
        TableCol('Giá bán', flex: 19),
        TableCol('Ghi chú', flex: 21),
        TableCol('Ảnh', width: _mediaColumn),
      ],
      rows: [
        for (final l in c.lines)
          FlexTableRow(
            minHeight: 73,
            color: l.isOff
                ? AppColors.attentionRow
                : l.isPending
                ? AppColors.subtle
                : AppColors.surface,
            below: _belowName(_tabletCheckBelow(l)),
            cells: [
              _nameBlock(l.line, l.line.packaging.label),
              _amountCell(l.line, l.line.expectedQty),
              CompactNumberField(
                controller: _receivedOf(l),
                height: 48,
                hint: 'Nhập',
                suffix: l.line.unit,
                warn: l.isOff,
                decimal: true,
                onChanged: (t) => _onReceived(c, l, t),
                trailing: FullSegment(
                  value: l.isFull,
                  onChanged: (v) => _toggleFull(c, l, v),
                ),
              ),
              // Cột đủ rộng thì ghi rõ giá của một thùng hay một ký.
              LayoutBuilder(
                builder: (context, box) => CompactNumberField(
                  controller: _priceOf(l),
                  height: 48,
                  hint: 'Nhập giá',
                  suffix: box.maxWidth >= 160 ? 'đ/${l.line.unit}' : 'đ',
                  inputFormatters: [MoneyInputFormatter()],
                  onChanged: (t) => _onPrice(c, l, t),
                ),
              ),
              _noteField(c, l, inTable: true),
              MediaSquareButton(
                label: mediaShortText(l.media),
                busy: l.uploading > 0,
                onTap: () => _media(c.receipt, l.line),
              ),
            ],
          ),
      ],
    );
  }

  // ---------------------------------------------------------------- Dùng chung

  /// Ảnh sản phẩm, tên, nhà cung cấp và quy cách ("Bịch 10 kg"), dùng ở bảng trên tablet.
  Widget _nameBlock(ReceiptLine l, String sub) => _nameRow(
    l,
    Text(sub, style: AppText.s(12.5, c: AppColors.textSecondary, lh: 16.5)),
  );

  /// Như [_nameBlock] cho thẻ trên điện thoại: dòng cuối là số trên phiếu, đổi ra đơn vị gốc.
  /// [tag] là nhãn tình trạng đứng cùng hàng với tên.
  Widget _phoneNameBlock(ReceiptLine l, {Widget? tag}) =>
      _nameRow(l, _ExpectedText(l), size: 48, tag: tag);

  Widget _nameRow(ReceiptLine l, Widget sub, {double size = 40, Widget? tag}) =>
      ThumbRow(
        name: l.productName,
        url: l.imageUrl,
        size: size,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    l.productName,
                    style: AppText.s(15, w: AppText.semibold, lh: 19.5),
                  ),
                ),
                if (tag != null) ...[const SizedBox(width: 8), tag],
              ],
            ),
            SupplierText(l.supplierName),
            sub,
          ],
        ),
      );
}

/// "2 ảnh, 1 video" hoặc "Không có".
String _mediaText(List<ReceiptMedia> media) {
  final photos = media.where((m) => !m.isVideo).length;
  final videos = media.length - photos;
  final parts = [
    if (photos > 0) '$photos ảnh',
    if (videos > 0) '$videos video',
  ];
  return parts.isEmpty ? 'Không có' : parts.join(', ');
}

/// "2 thùng (20 kg)"; nhập theo ký hay bó thì chỉ "20 kg".
String _amount(ReceiptLine l, double n) {
  final base = l.inBaseUnit(n);
  return '${qty(n)} ${l.unit}${base == null ? '' : ' ($base)'}';
}

/// "Phiếu 12 thùng × 10 kg = 120 kg", số đậm để so với hàng đang đếm. Nhập theo ký hay bó thì
/// chỉ "Phiếu 80 kg". Quy cách có tên riêng ("Thùng xốp 10 kg") thì ghi tên đó ra.
class _ExpectedText extends StatelessWidget {
  const _ExpectedText(this.line);
  final ReceiptLine line;

  @override
  Widget build(BuildContext context) {
    final l = line;
    final strong = AppText.s(12.5, w: AppText.semibold, lh: 17);
    // Số và đơn vị không tách ra hai dòng.
    String keep(String text) => text.replaceAll(' ', '\u00A0');
    final each = l.inBaseUnit(1);
    final total = l.inBaseUnit(l.expectedQty);
    final plain =
        each != null &&
        l.packaging.label.toLowerCase() == '${l.unit} $each'.toLowerCase();
    return Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text: each == null || plain
                ? 'Phiếu '
                : '${l.packaging.label}, phiếu ',
          ),
          TextSpan(
            text: keep('${qty(l.expectedQty)} ${l.unit}'),
            style: strong,
          ),
          if (total != null) ...[
            TextSpan(text: plain ? ' × ${keep(each)} = ' : ' = '),
            TextSpan(text: keep(total), style: strong),
          ],
        ],
      ),
      style: AppText.s(12.5, c: AppColors.textSecondary, lh: 17),
    );
  }
}

Widget _offNote(LineCheck l) => Text(
  l.isOver
      ? 'Dư ${_amount(l.line, l.surplus)} so với phiếu, chờ thương lái lập phiếu riêng'
      : l.received == 0
      ? 'Hàng không về, thiếu ${_amount(l.line, l.line.expectedQty)} so với phiếu'
      : 'Thiếu ${_amount(l.line, l.shortage)} so với phiếu',
  style: AppText.s(12.5, w: AppText.semibold, c: _offText, lh: 18),
);

/// Phần dư của dòng đã nhận đang ở đâu; `null` khi dòng không dư.
String? _overStateText(ReceiptLine l) => !l.isOver
    ? null
    : switch (l.overState) {
        'receipted' =>
          '${qty(l.overQty)} ${l.unit}, thương lái đã lập phiếu riêng.',
        'dismissed' =>
          '${qty(l.overQty)} ${l.unit}, thương lái bỏ qua nên không nhập kho.',
        _ =>
          '${qty(l.overQty)} ${l.unit}, chưa vào kho, chờ thương lái lập phiếu riêng.',
      };

/// "Đã kiểm 5 trên 6 dòng. 4 đủ, 1 thiếu, còn Hành lá."
Widget _summaryText(ReceiptCheck c, {required bool tablet}) {
  final full = c.full.length;
  final short = c.short.length;
  final over = c.over.length;
  final pending = c.pending;
  final parts = [
    if (full > 0) tablet ? '$full dòng đủ' : '$full đủ',
    if (short > 0) tablet ? '$short dòng thiếu' : '$short thiếu',
    if (over > 0) tablet ? '$over dòng dư' : '$over dư',
    if (pending.isNotEmpty)
      'còn ${pending.map((l) => l.line.label).join(', ')}',
  ];
  final size = tablet ? 15.0 : 14.0;
  final lh = tablet ? 22.0 : 20.5;
  return Text.rich(
    TextSpan(
      children: [
        TextSpan(
          text: 'Đã kiểm ${c.checkedCount} trên ${c.lines.length} dòng.',
          style: AppText.s(size, w: AppText.semibold, lh: lh),
        ),
        if (parts.isNotEmpty)
          TextSpan(
            text: ' ${parts.join(', ')}.',
            style: AppText.s(size, c: AppColors.textSecondary, lh: lh),
          ),
      ],
    ),
    maxLines: 2,
    overflow: TextOverflow.ellipsis,
  );
}

/// Thanh dưới của C02 trên điện thoại: dòng tóm tắt và nút cập nhật.
class _PhoneSubmitBar extends StatelessWidget {
  const _PhoneSubmitBar({required this.check, required this.onSubmit});
  final ReceiptCheck check;
  final VoidCallback onSubmit;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 11.5, 16, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _summaryText(check, tablet: false),
              const SizedBox(height: 10.5),
              AppButton(
                label: 'Cập nhật đã nhận hàng',
                icon: AppIcons.check,
                height: 54,
                expand: true,
                onPressed: onSubmit,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
