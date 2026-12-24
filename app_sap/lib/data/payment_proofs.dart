import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import 'offline/network.dart';
import 'session.dart';
import 'transfer_qr.dart';

/// Số ảnh tối đa của một đơn hoặc một lần thu nợ, như máy chủ (`PaymentProofService::MAX_IMAGES`).
const kMaxPaymentProofs = 5;

/// Cỡ tối đa của một ảnh máy chủ nhận. Ảnh đã thu nhỏ lúc chọn nên thường dưới 1 MB.
const kPaymentProofMaxBytes = 10 * 1024 * 1024;

/// Một ảnh chứng minh thanh toán đã lưu trên máy chủ (`proofs` của chi tiết đơn và lần thu nợ).
@immutable
class PaymentProof {
  const PaymentProof({
    required this.id,
    required this.url,
    required this.createdAt,
    this.uploadedBy,
    this.canDelete = false,
  });

  factory PaymentProof.fromJson(Json j) => PaymentProof(
    id: j.integer('id'),
    url: j.str('url'),
    createdAt: j.date('created_at'),
    uploadedBy: j.strOrNull('uploaded_by'),
    canDelete: j.flag('can_delete'),
  );

  final int id;

  /// Tải kèm token, như ảnh sản phẩm.
  final String url;
  final DateTime createdAt;
  final String? uploadedBy;

  /// Ca đã thêm ảnh còn mở: xóa được ảnh chọn nhầm. Chốt ca rồi thì ảnh giữ lại để đối chiếu.
  final bool canDelete;
}

/// Một ảnh đang gửi, hoặc gửi chưa được ([error]).
@immutable
class ProofUpload {
  const ProofUpload({
    required this.key,
    required this.target,
    required this.bytes,
    required this.filename,
    this.error,
    this.offline = false,
  });

  /// Mã `Idempotency-Key`: gửi lại vì mất phản hồi thì máy chủ vẫn chỉ lưu một ảnh.
  final String key;
  final TransferTarget target;
  final Uint8List bytes;
  final String filename;

  /// Câu báo lỗi của lần gửi gần nhất; `null` là đang gửi.
  final String? error;

  /// Lỗi vì mất mạng: có mạng lại thì tự gửi lại.
  final bool offline;

  bool get failed => error != null;

  ProofUpload _with({String? error, bool offline = false}) => ProofUpload(
    key: key,
    target: target,
    bytes: bytes,
    filename: filename,
    error: error,
    offline: offline,
  );
}

@immutable
class PaymentProofsState {
  const PaymentProofsState({
    this.uploads = const [],
    this.added = const {},
    this.removed = const {},
  });

  /// Ảnh đang gửi hoặc gửi chưa được, của mọi chứng từ.
  final List<ProofUpload> uploads;

  /// Ảnh vừa thêm ở máy này, theo chứng từ. Màn đang mở giữ bản chứng từ tải từ trước nên phải
  /// ghép thêm; tải lại chứng từ thì ảnh đã có sẵn trong đó.
  final Map<TransferTarget, List<PaymentProof>> added;

  /// Ảnh vừa xóa ở máy này.
  final Set<int> removed;

  List<ProofUpload> uploadsOf(TransferTarget target) => [
    for (final u in uploads)
      if (u.target == target) u,
  ];

  /// Các ảnh của chứng từ: [saved] là ảnh máy chủ trả kèm chứng từ, cộng ảnh vừa thêm, bớt ảnh
  /// vừa xóa ở máy này.
  List<PaymentProof> of(TransferTarget target, List<PaymentProof> saved) {
    final known = {for (final p in saved) p.id};
    return [
      for (final p in [
        ...saved,
        for (final p in added[target] ?? const <PaymentProof>[])
          if (!known.contains(p.id)) p,
      ])
        if (!removed.contains(p.id)) p,
    ];
  }

  PaymentProofsState _copy({
    List<ProofUpload>? uploads,
    Map<TransferTarget, List<PaymentProof>>? added,
    Set<int>? removed,
  }) => PaymentProofsState(
    uploads: uploads ?? this.uploads,
    added: added ?? this.added,
    removed: removed ?? this.removed,
  );
}

/// Ảnh chứng minh thanh toán của đơn bán và lần thu nợ. Giữ ngoài các hộp thoại để đóng hộp
/// "Đã lưu đơn" giữa chừng thì ảnh vẫn gửi tiếp; mất mạng giữa chừng thì có mạng tự gửi lại.
/// Ảnh chưa gửi chỉ nằm trong bộ nhớ: tắt hẳn app thì phải chọn lại ở chi tiết đơn.
final paymentProofsProvider =
    NotifierProvider<PaymentProofsNotifier, PaymentProofsState>(
      PaymentProofsNotifier.new,
    );

class PaymentProofsNotifier extends Notifier<PaymentProofsState> {
  /// Tăng khi đổi tài khoản: ảnh của người trước gửi xong muộn thì bỏ kết quả.
  int _account = 0;

  @override
  PaymentProofsState build() {
    ref.watch(accountProvider);
    _account++;
    ref.listen(networkProvider, (before, online) {
      if (!online || before != false) return;
      for (final u in state.uploads) {
        if (u.offline) unawaited(retry(u.key));
      }
    });
    return const PaymentProofsState();
  }

  /// Gửi các ảnh vừa chọn ([files]: nội dung và tên tệp), lần lượt từng ảnh để đúng thứ tự và
  /// không nghẽn mạng 4G ở chợ. Ảnh nào lỗi thì nằm lại trong [PaymentProofsState.uploads].
  Future<void> add(
    TransferTarget target,
    List<(Uint8List, String)> files,
  ) async {
    final account = _account;
    final uploads = [
      for (final (bytes, name) in files)
        ProofUpload(
          key: ApiClient.newIdempotencyKey(),
          target: target,
          bytes: bytes,
          filename: name.isEmpty ? 'anh-thanh-toan.jpg' : name,
        ),
    ];
    state = state._copy(uploads: [...state.uploads, ...uploads]);
    for (final u in uploads) {
      // Đổi tài khoản giữa chừng: thôi gửi, không để ảnh đi bằng phiên của người sau.
      if (!ref.mounted || account != _account) return;
      await _send(u);
    }
  }

  /// Gửi lại một ảnh gửi chưa được.
  Future<void> retry(String key) async {
    final upload = state.uploads.where((u) => u.key == key).firstOrNull;
    if (upload == null || !upload.failed) return;
    final again = upload._with();
    _put(again);
    await _send(again);
  }

  /// Bỏ một ảnh gửi chưa được.
  void discard(String key) => state = state._copy(
    uploads: [
      for (final u in state.uploads)
        if (u.key != key || !u.failed) u,
    ],
  );

  /// Xóa một ảnh đã lưu. Lỗi (ca đã chốt, mất mạng) thì ném [ApiException].
  Future<void> remove(PaymentProof proof) async {
    final account = _account;
    try {
      await ApiClient.instance.delete(ApiPaths.paymentProof(proof.id));
    } on ApiException catch (e) {
      // Đã bị xóa ở máy khác: coi như xóa xong.
      if (!e.isNotFound) rethrow;
    }
    if (!ref.mounted || account != _account) return;
    state = state._copy(removed: {...state.removed, proof.id});
  }

  void _put(ProofUpload upload) => state = state._copy(
    uploads: [
      for (final u in state.uploads)
        if (u.key == upload.key) upload else u,
    ],
  );

  Future<void> _send(ProofUpload upload) async {
    final account = _account;
    final target = upload.target;
    try {
      final res = await ApiClient.instance.upload(
        target.isCollection
            ? ApiPaths.collectionProofs(target.id)
            : ApiPaths.saleProofs(target.id),
        data: Stream.value(upload.bytes),
        length: upload.bytes.length,
        filename: upload.filename,
        field: 'image',
        idempotencyKey: upload.key,
      );
      final proof = PaymentProof.fromJson(res.obj('data'));
      if (!ref.mounted || account != _account) return;
      state = state._copy(
        uploads: [
          for (final u in state.uploads)
            if (u.key != upload.key) u,
        ],
        added: {
          ...state.added,
          target: [...?state.added[target], proof],
        },
      );
    } on Object catch (e) {
      if (!ref.mounted || account != _account) return;
      _put(
        upload._with(
          error: e is ApiException
              ? e.fieldError('image') ?? e.message
              : 'Không gửi được ảnh. Thử lại sau ít phút.',
          offline: e is ApiException && e.isNetwork,
        ),
      );
    }
  }
}

/// Chọn ảnh chứng minh thanh toán trên máy: chụp một ảnh, hoặc chọn nhiều ảnh có sẵn (tối đa
/// `limit`), thu nhỏ ngay trên máy.
typedef PickProofs =
    Future<List<XFile>> Function(ImageSource source, int limit);

/// Bài thử thay bằng ảnh giả ([ProofPicker.debugSet]).
final proofPickerProvider = NotifierProvider<ProofPicker, PickProofs>(
  ProofPicker.new,
);

class ProofPicker extends Notifier<PickProofs> {
  static const _side = 2000.0;
  static const _quality = 85;

  @override
  PickProofs build() => (source, limit) async {
    final picker = ImagePicker();
    // Còn chỗ cho đúng một ảnh thì chọn một (chọn nhiều phải từ hai ảnh trở lên).
    if (source == ImageSource.camera || limit < 2) {
      return [
        ?await picker.pickImage(
          source: source,
          maxWidth: _side,
          maxHeight: _side,
          imageQuality: _quality,
        ),
      ];
    }
    return picker.pickMultiImage(
      maxWidth: _side,
      maxHeight: _side,
      imageQuality: _quality,
      limit: limit,
    );
  };

  @visibleForTesting
  void debugSet(PickProofs pick) => state = pick;
}
