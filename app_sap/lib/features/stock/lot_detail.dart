import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/riverpod.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../receive/widgets/receive_widgets.dart';
import 'repack_sheet.dart';
import 'stock_api.dart';
import 'stock_data.dart';
import 'widgets/stat_strip.dart';
import '../../widgets/supplier_text.dart';

const _changeHint =
    'Đổi được bất cứ lúc nào khi lô còn hàng. Bán thấp hơn giá cho lái thì vựa lỗ trên phần đó.';

/// Chi tiết một lô đang mở ở D02 và giá đang nhập. Giữ bởi [LotEditorNotifier],
/// dùng chung cho màn điện thoại và ngăn phải tablet.
@immutable
class LotEditor {
  const LotEditor({
    required this.id,
    this.lot,
    this.error,
    this.saving = false,
    this.fieldError,
    this.priceText = '',
    this.packagingId,
  });

  /// `null` khi đường dẫn không phải id số.
  final int? id;

  final LotDetail? lot;
  final Object? error;
  final bool saving;

  /// Lỗi hiện dưới ô giá.
  final String? fieldError;

  /// Chữ trong ô "Giá bán mặc định".
  final String priceText;

  /// Quy cách riêng của lô đang sửa giá; `null` là quy cách nhập của lô.
  final int? packagingId;

  /// Quy cách riêng ứng với [packagingId].
  LotPackaging? get own =>
      lot?.ownPackagings.where((p) => p.id == packagingId).firstOrNull;

  /// Giá đang có của quy cách đang sửa.
  int? get currentPrice => switch (own) {
    final p? => p.salePrice,
    null => lot?.lot.defaultSalePrice,
  };

  /// "bịch", "thùng": một đơn vị của giá đang sửa.
  String get priceUnit => own?.unitName ?? lot?.lot.unitName ?? '';

  /// Giá cho lái quy theo quy cách đang sửa giá.
  int? get baoPrice => switch (lot?.lot) {
    final l? => l.baoPriceOf(own?.baseQty ?? l.unitBaseQty),
    null => null,
  };

  bool get loading => id != null && lot == null && error == null;

  static const _keep = Object();

  LotEditor _copy({
    LotDetail? lot,
    Object? error = _keep,
    bool? saving,
    Object? fieldError = _keep,
    String? priceText,
    Object? packagingId = _keep,
  }) => LotEditor(
    id: id,
    lot: lot ?? this.lot,
    error: identical(error, _keep) ? this.error : error,
    saving: saving ?? this.saving,
    fieldError: identical(fieldError, _keep)
        ? this.fieldError
        : fieldError as String?,
    priceText: priceText ?? this.priceText,
    packagingId: identical(packagingId, _keep)
        ? this.packagingId
        : packagingId as int?,
  );
}

/// Câu báo sau khi lưu giá: màn hiện câu này rồi đóng.
typedef LotSaved = ({String message, ToastTone? tone});

/// Lô đang mở ở D02, theo id lô trên đường dẫn (`/ton-kho/:lotId`). Đóng màn là bỏ.
final lotEditorProvider = NotifierProvider.autoDispose
    .family<LotEditorNotifier, LotEditor, String>(LotEditorNotifier.new);

/// Tải chi tiết lô và đổi giá bán mặc định (`GET /lots/{id}`, `PUT /lots/{id}/default-price`).
class LotEditorNotifier extends Notifier<LotEditor> {
  LotEditorNotifier(this.lotId);

  /// Id lô lấy từ đường dẫn.
  final String lotId;

  /// Xong lần tải đầu.
  late Future<void> ready;

  /// Tạo khi bấm Lưu, giữ tới khi lưu xong để gửi lại khi mất mạng.
  String? _idempotencyKey;

  /// Tăng mỗi lần dựng lại từ đầu: kết quả của lần trước về muộn thì bỏ.
  int _epoch = 0;

  @override
  LotEditor build() {
    _epoch++;
    _idempotencyKey = null;
    final id = int.tryParse(lotId);
    ready = id == null ? Future<void>.value() : Future.microtask(load);
    return LotEditor(id: id);
  }

  Future<void> load() async {
    if (!ref.mounted) return;
    final id = state.id;
    if (id == null) return;
    final epoch = _epoch;
    try {
      final fresh = await fetchLot(id);
      if (!ref.mounted || epoch != _epoch) return;
      // Ô chưa sửa (hoặc mới mở) thì điền giá hiện tại của lô.
      final untouched =
          state.lot == null ||
          parseMoney(state.priceText) == (state.currentPrice ?? 0);
      if (untouched) {
        show(fresh);
      } else {
        state = state._copy(lot: fresh, error: null);
      }
    } catch (e) {
      if (!ref.mounted || epoch != _epoch) return;
      state = state._copy(error: e);
    }
  }

  void retry() {
    state = state._copy(error: null);
    load();
  }

  /// Hiện lô [fresh] vừa nhận từ máy chủ (tải lại, phân lại hàng xong): ô giá về giá của quy cách
  /// đang bày bán.
  void show(LotDetail fresh) {
    state = state._copy(lot: fresh, error: null, fieldError: null);
    selectPackaging(fresh.lot.salePackaging?.id);
  }

  /// Chọn quy cách để sửa giá: ô giá lấy giá đang có của quy cách đó.
  void selectPackaging(int? packagingId) {
    _idempotencyKey = null;
    final next = state._copy(packagingId: packagingId, fieldError: null);
    final p = next.currentPrice;
    state = next._copy(priceText: p == null ? '' : number(p));
  }

  /// Người dùng gõ ô giá.
  void setPrice(String text) {
    if (text != state.priceText) state = state._copy(priceText: text);
  }

  /// Lưu giá mới. Trả về câu báo khi đóng được màn, `null` khi còn phải sửa
  /// (lỗi ở [LotEditor.fieldError]).
  Future<LotSaved?> save() async {
    final d = state.lot;
    if (d == null || state.saving) return null;
    final l = d.lot;
    final price = parseMoney(state.priceText);
    if (price <= 0) {
      state = state._copy(fieldError: 'Nhập giá bán mặc định lớn hơn 0đ');
      return null;
    }
    if (price == state.currentPrice) {
      return (
        message: 'Giá bán mặc định giữ nguyên ${money(price)}',
        tone: null,
      );
    }
    final key = _idempotencyKey ??= ApiClient.newIdempotencyKey();
    final epoch = _epoch;
    final own = state.own;
    final bao = state.baoPrice;
    // Lấy trước khi chờ máy chủ: lưu xong vẫn báo được cho màn tồn kho dù màn này đã đóng.
    final stock = ref.read(stockRevisionProvider.notifier);
    state = state._copy(saving: true, fieldError: null);
    try {
      final (fresh, belowBao) = await updateLotDefaultPrice(
        l.id,
        price,
        packagingId: own?.id,
        idempotencyKey: key,
      );
      _idempotencyKey = null;
      stock.bump();
      if (ref.mounted && epoch == _epoch) {
        state = state._copy(lot: fresh, saving: false);
      }
      final what =
          '${productLabel(l.productName, l.supplierName)} lô ${dayMonth(l.receivedAt)} thành ${money(price)}${own == null ? '' : ' một ${own.unitName}'}';
      final warn = belowBao && bao != null;
      return (
        message: warn
            ? 'Đã đổi giá bán mặc định $what. Giá này thấp hơn giá cho lái ${money(bao)}, vựa lỗ trên phần bán theo giá này.'
            : 'Đã đổi giá bán mặc định $what',
        tone: warn ? ToastTone.warn : ToastTone.success,
      );
    } on ApiException catch (e) {
      if (!e.isNetwork) _idempotencyKey = null;
      if (!ref.mounted || epoch != _epoch) return null;
      state = state._copy(
        fieldError: e.fieldError('default_sale_price') ?? e.message,
      );
      // Lô vừa bán hết (LOT_EMPTY): tải lại để thấy lô không đổi giá được nữa.
      if (e.isConflict) await load();
      if (ref.mounted && epoch == _epoch) state = state._copy(saving: false);
      return null;
    } catch (e) {
      if (ref.mounted && epoch == _epoch) {
        state = state._copy(saving: false, fieldError: errorText(e));
      }
      return null;
    }
  }
}

/// Phần thân D02 dùng chung cho màn điện thoại và ngăn phải tablet.
class LotDetailBody extends ConsumerStatefulWidget {
  const LotDetailBody({super.key, required this.lotId, required this.tablet});

  /// Khóa của [lotEditorProvider].
  final String lotId;
  final bool tablet;

  @override
  ConsumerState<LotDetailBody> createState() => _LotDetailBodyState();
}

class _LotDetailBodyState extends ConsumerState<LotDetailBody> {
  late final TextEditingController _controller;

  @override
  void initState() {
    super.initState();
    _controller = TextEditingController(
      text: ref.read(lotEditorProvider(widget.lotId)).priceText,
    );
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final provider = lotEditorProvider(widget.lotId);
    // Tải lại lô mà ô chưa sửa thì ô lấy giá hiện tại của lô.
    ref.listen(provider.select((s) => s.priceText), (_, next) {
      if (_controller.text != next) _controller.text = next;
    });
    final editor = ref.watch(provider);
    final tablet = widget.tablet;
    final d = editor.lot;
    if (d == null) return const SizedBox.shrink();
    final l = d.lot;
    final per = 'một ${l.unitName}';
    final profit = d.profit;
    final strip = StatStrip(
      size: tablet ? StatStripSize.sheet : StatStripSize.compact,
      items: [
        StatStripItem(
          'Thực nhận',
          lotUnits(l, d.netReceivedUnits),
          caption: d.adjustedUnits == 0
              ? null
              : 'thương lái ${d.adjustedUnits > 0 ? 'thêm' : 'bớt'} ${qty(d.adjustedUnits.abs())}',
        ),
        StatStripItem('Đã bán', lotUnits(l, d.soldUnits)),
        StatStripItem(
          'Còn lại',
          lotRemaining(l),
          // Đã phân lại hàng thì ghi thêm số theo đơn vị gốc để đối chiếu với số nhận.
          caption: d.repacks.isEmpty || l.saleUnitName == l.baseUnit
              ? null
              : '${qty(l.remainingQty)} ${l.baseUnit}',
        ),
      ],
    );
    final box = SummaryBox(
      lines: [
        if (l.supplierName case final supplier?)
          SummaryLine('Nhà cung cấp', supplier),
        SummaryLine(
          'Giá cho lái',
          l.baoPrice == null
              ? 'Chưa có giá cho lái'
              : '${money(l.baoPrice!)} $per',
        ),
        SummaryLine(
          'Giá bán bình quân',
          d.avgSalePrice == null
              ? 'Chưa bán'
              : '${money(d.avgSalePrice!)} $per',
        ),
        SummaryLine(
          'Hao hụt',
          d.shrinkQty > 0 ? '${qty(d.shrinkQty)} ${l.baseUnit}' : 'Không có',
          valueColor: d.shrinkQty > 0 ? AppColors.danger : null,
        ),
        SummaryLine(
          'Lợi nhuận của vựa trên lô',
          profit == null ? 'Chưa tính được' : money(profit),
          valueColor: profit != null && profit < 0 ? AppColors.danger : null,
        ),
      ],
    );
    final price = parseMoney(editor.priceText);
    final bao = editor.baoPrice;
    final below = bao != null && price > 0 && price < bao;
    final now = editor.currentPrice;
    final current = now == null
        ? 'Lô chưa có giá bán mặc định.'
        : 'Đang là ${money(now)}.';
    final notifier = ref.read(provider.notifier);
    final field = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Lô có quy cách riêng (đã phân lại hàng): chọn quy cách để sửa giá.
        if (d.ownPackagings.isNotEmpty) ...[
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final p in <LotPackaging?>[...d.ownPackagings, null])
                ChoiceChipButton(
                  label: p?.label ?? l.packagingLabel,
                  selected: editor.packagingId == p?.id,
                  onTap: editor.saving
                      ? null
                      : () => notifier.selectPackaging(p?.id),
                ),
            ],
          ),
          const SizedBox(height: 12),
        ],
        FieldLabel('Giá bán mặc định một ${editor.priceUnit}'),
        AppTextField(
          controller: _controller,
          height: tablet ? 54 : 56,
          fontSize: tablet ? 22 : 24,
          fontWeight: AppText.semibold,
          textAlign: TextAlign.right,
          keyboardType: TextInputType.number,
          inputFormatters: [MoneyInputFormatter()],
          autofocus: d.canChangeDefaultPrice && d.ownPackagings.isEmpty,
          enabled: d.canChangeDefaultPrice && !editor.saving,
          onChanged: notifier.setPrice,
        ),
        if (editor.fieldError != null)
          FieldHint(editor.fieldError!, error: true)
        else if (!d.canChangeDefaultPrice)
          const FieldHint(
            'Lô đã hết hàng nên không đổi giá bán mặc định nữa.',
            error: true,
          )
        else if (below)
          FieldHint(
            'Thấp hơn giá cho lái ${money(bao)}: bán theo giá này thì vựa lỗ.',
            error: true,
          )
        else
          FieldHint('$current Giá mới chỉ áp dụng cho đơn tạo sau.'),
      ],
    );
    final history = d.adjustments.isEmpty && d.repacks.isEmpty
        ? null
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (d.repacks.isNotEmpty)
                _RepackHistory(detail: d, tablet: tablet),
              if (d.repacks.isNotEmpty && d.adjustments.isNotEmpty)
                const SizedBox(height: 16),
              if (d.adjustments.isNotEmpty)
                _AdjustmentHistory(detail: d, tablet: tablet),
            ],
          );
    // Hàng để lâu có trái hư: bỏ phần hư, đóng phần còn lại sang quy cách khác cho riêng lô này.
    final repack = d.canRepack
        ? AppButton(
            label: 'Phân lại hàng',
            icon: AppIcons.package,
            variant: ButtonVariant.secondary,
            expand: true,
            onPressed: editor.saving
                ? null
                : () async {
                    final fresh = await showRepackSheet(context, d);
                    if (fresh == null) return;
                    notifier.show(fresh);
                    if (!context.mounted) return;
                    showToast(
                      context,
                      'Đã phân lại hàng, lô còn ${lotRemaining(fresh.lot)}',
                      tone: ToastTone.success,
                    );
                  },
          )
        : null;

    if (tablet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          strip,
          const SizedBox(height: 14),
          box,
          const SizedBox(height: 13),
          if (repack != null) ...[repack, const SizedBox(height: 15)],
          field,
          if (history != null) ...[const SizedBox(height: 18), history],
        ],
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        strip,
        const SizedBox(height: 12),
        box,
        const SizedBox(height: 12),
        if (repack != null) ...[repack, const SizedBox(height: 12)],
        AppCard(
          padding: const EdgeInsets.fromLTRB(14, 13.5, 14, 16),
          child: field,
        ),
        const SizedBox(height: 11.5),
        const Callout(_changeHint, tone: CalloutTone.warn),
        if (history != null) ...[const SizedBox(height: 16), history],
      ],
    );
  }
}

/// Lịch sử thương lái điều chỉnh tồn trên lô, mới nhất trước.
class _AdjustmentHistory extends StatelessWidget {
  const _AdjustmentHistory({required this.detail, required this.tablet});

  final LotDetail detail;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final l = detail.lot;
    String signed(double v) => '${v > 0 ? '+' : ''}${qty(v)}';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle('Thương lái điều chỉnh tồn', size: tablet ? 15.5 : 15),
        const SizedBox(height: 8),
        Container(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.lg),
            border: Border.all(color: AppColors.divider),
          ),
          child: Column(
            children: [
              for (var i = 0; i < detail.adjustments.length; i++)
                Container(
                  decoration: BoxDecoration(
                    border: i == 0
                        ? null
                        : Border(top: BorderSide(color: AppColors.divider)),
                  ),
                  padding: const EdgeInsets.fromLTRB(14, 10, 14, 11),
                  child: Builder(
                    builder: (context) {
                      final a = detail.adjustments[i];
                      final who = a.user == null ? '' : ', ${a.user}';
                      return Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  '${qty(a.beforeUnits)} thành ${lotUnits(l, a.afterUnits)}',
                                  style: AppText.s(
                                    15,
                                    w: AppText.semibold,
                                    lh: 21,
                                  ),
                                ),
                              ),
                              StatusTag(
                                signed(a.deltaUnits),
                                tone: a.deltaUnits < 0
                                    ? TagTone.orange
                                    : TagTone.success,
                              ),
                            ],
                          ),
                          Text(
                            '${dayMonth(a.createdAt)} ${time(a.createdAt)}$who',
                            style: AppText.s(
                              12.5,
                              c: AppColors.textSecondary,
                              lh: 18,
                            ),
                          ),
                          if (a.note != null && a.note!.trim().isNotEmpty)
                            Text(
                              a.note!,
                              style: AppText.s(
                                13.5,
                                c: AppColors.textLabel,
                                lh: 19.5,
                              ),
                            ),
                        ],
                      );
                    },
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Các lần phân lại hàng của lô, mới nhất trước.
class _RepackHistory extends StatelessWidget {
  const _RepackHistory({required this.detail, required this.tablet});

  final LotDetail detail;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final unit = detail.lot.baseUnit;
    final sub = AppText.s(12.5, c: AppColors.textSecondary, lh: 18);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle('Phân lại hàng', size: tablet ? 15.5 : 15),
        const SizedBox(height: 8),
        Container(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.lg),
            border: Border.all(color: AppColors.divider),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (i, r) in detail.repacks.indexed)
                Container(
                  decoration: BoxDecoration(
                    border: i == 0
                        ? null
                        : Border(top: BorderSide(color: AppColors.divider)),
                  ),
                  padding: const EdgeInsets.fromLTRB(14, 10, 14, 11),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        r.packagingLabel == null
                            ? 'Bỏ hàng hư, giữ quy cách cũ'
                            : '${r.whole ? 'Phân hết sang' : 'Phân thêm'} ${r.packagingLabel}'
                                  '${r.salePrice == null ? '' : ', giá ${money(r.salePrice!)}'}',
                        style: AppText.s(15, w: AppText.semibold, lh: 21),
                      ),
                      Text(
                        r.spoiledQty > 0
                            ? 'Bỏ hư ${qty(r.spoiledQty)} $unit, còn ${qty(r.afterQty)} $unit'
                            : 'Không có hàng hư, còn ${qty(r.afterQty)} $unit',
                        style: AppText.s(
                          13.5,
                          c: AppColors.textLabel,
                          lh: 19.5,
                        ),
                      ),
                      if (r.note case final note? when note.trim().isNotEmpty)
                        Text(
                          note,
                          style: AppText.s(
                            13.5,
                            c: AppColors.textLabel,
                            lh: 19.5,
                          ),
                        ),
                      Text(
                        '${dayMonth(r.createdAt)} ${time(r.createdAt)}'
                        '${r.user == null ? '' : ', ${r.user}'}',
                        style: sub,
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Khung xương lúc đang tải chi tiết lô (điện thoại).
class _LotSkeleton extends StatelessWidget {
  const _LotSkeleton();

  @override
  Widget build(BuildContext context) => const Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      StatStrip(
        loading: true,
        items: [
          StatStripItem('Thực nhận', ''),
          StatStripItem('Đã bán', ''),
          StatStripItem('Còn lại', ''),
        ],
      ),
      SizedBox(height: 12),
      SkeletonListCard(lines: 3),
    ],
  );
}

/// D02 trên điện thoại: màn riêng `/ton-kho/:lotId`.
class LotDetailScreen extends ConsumerWidget {
  const LotDetailScreen({super.key, required this.lotId});
  final String lotId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    void back() => goBack(context, '/ton-kho');
    final provider = lotEditorProvider(lotId);
    final editor = ref.watch(provider);
    final d = editor.lot;
    if (d == null) {
      final Widget body;
      if (editor.id == null) {
        body = const EmptyState(
          icon: AppIcons.package,
          title: 'Không tìm thấy lô',
          message: 'Lô này đã bán hết hoặc không còn trong tồn kho của vựa.',
        );
      } else if (editor.error != null) {
        body = LoadErrorView(
          error: editor.error!,
          onRetry: ref.read(provider.notifier).retry,
        );
      } else {
        body = const SingleChildScrollView(
          padding: EdgeInsets.fromLTRB(16, 14, 16, 16),
          child: _LotSkeleton(),
        );
      }
      return AppPage(
        tab: NavTab.stock,
        title: 'Chi tiết lô',
        onBack: back,
        tabletShowsBack: true,
        background: AppColors.surface,
        body: body,
      );
    }
    return AppPage(
      tab: NavTab.stock,
      title: lotTitle(d.lot),
      subtitle: lotSubtitle(d.lot),
      onBack: back,
      tabletShowsBack: true,
      background: AppColors.surface,
      phoneBottom: PhoneActionBar(
        children: [
          AppButton(
            label: 'Hủy',
            variant: ButtonVariant.secondary,
            onPressed: back,
          ),
          AppButton(
            label: 'Lưu giá mới',
            loading: editor.saving,
            onPressed: d.canChangeDefaultPrice
                ? () async {
                    final saved = await ref.read(provider.notifier).save();
                    if (saved == null || !context.mounted) return;
                    showToast(context, saved.message, tone: saved.tone);
                    back();
                  }
                : null,
          ),
        ],
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: LotDetailBody(lotId: lotId, tablet: false),
      ),
    );
  }
}

/// Đang mở ngăn chi tiết lô (chặn bấm hai lần lúc đang tải).
bool _sheetOpening = false;

/// D02 trên tablet: ngăn phải rộng 480 nổi trên màn tồn kho.
/// Tải lô xong mới mở ngăn để đầu ngăn có tên lô như Figma.
Future<void> showLotSheet(BuildContext context, String lotId) async {
  if (_sheetOpening) return;
  _sheetOpening = true;
  final provider = lotEditorProvider(lotId);
  final providers = context.providers;
  // Giữ lô trong lúc tải và suốt lúc ngăn mở; đóng ngăn là bỏ.
  final keep = providers.listen(provider, (_, _) {});
  try {
    try {
      await providers.read(provider.notifier).ready;
    } finally {
      _sheetOpening = false;
    }
    final loaded = providers.read(provider);
    final d = loaded.lot;
    if (!context.mounted || d == null) {
      if (context.mounted) {
        final e = loaded.error;
        e == null
            ? showToast(context, 'Không tìm thấy lô')
            : showApiError(context, e);
      }
      return;
    }
    await showSideSheet<void>(
      context,
      title: lotTitle(d.lot),
      subtitle: lotSubtitle(d.lot),
      width: 480,
      builder: (ctx) => LotDetailBody(lotId: lotId, tablet: true),
      footer: (ctx) => Consumer(
        builder: (ctx, ref, _) {
          final editor = ref.watch(provider);
          return Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Padding(
                padding: EdgeInsets.fromLTRB(22, 0, 22, 16),
                child: Callout(_changeHint, tone: CalloutTone.warn),
              ),
              ModalFooter(
                stretch: true,
                actions: [
                  AppButton(
                    label: 'Hủy',
                    variant: ButtonVariant.secondary,
                    onPressed: () => Navigator.of(ctx).pop(),
                  ),
                  AppButton(
                    label: 'Lưu giá mới',
                    icon: AppIcons.check,
                    loading: editor.saving,
                    onPressed: editor.lot?.canChangeDefaultPrice ?? false
                        ? () async {
                            final saved = await ref
                                .read(provider.notifier)
                                .save();
                            if (saved == null || !ctx.mounted) return;
                            showToast(ctx, saved.message, tone: saved.tone);
                            Navigator.of(ctx).pop();
                          }
                        : null,
                  ),
                ],
              ),
            ],
          );
        },
      ),
    );
  } finally {
    keep.close();
  }
}
