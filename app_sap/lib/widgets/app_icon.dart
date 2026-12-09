import 'package:flutter/widgets.dart';
import 'package:flutter_svg/flutter_svg.dart';

import '../core/theme.dart';

/// Bộ biểu tượng ở trang "Biểu tượng" của file Figma (nét 24 × 24).
enum AppIcons {
  leaf,
  shield,
  checkBox('check-box'),
  finger,
  alert,
  receipt,
  truck,
  package,
  users,
  clock,
  chart,
  bell,
  user,
  search,
  right,
  trash,
  x,
  minus,
  plus,
  del,
  check,
  info,
  wifiOff('wifi-off'),
  undo,
  edit,
  back,
  camera,
  lock,
  down,
  coins,
  tag,
  logout,
  spinner,
  history,
  calendar,
  menu;

  const AppIcons([this._file]);
  final String? _file;

  String get asset => 'assets/icons/${_file ?? name}.svg';
}

class AppIcon extends StatelessWidget {
  const AppIcon(
    this.icon, {
    super.key,
    this.size = 20,
    this.color = AppColors.text,
  });

  final AppIcons icon;
  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return SvgPicture.asset(
      icon.asset,
      width: size,
      height: size,
      colorFilter: ColorFilter.mode(color, BlendMode.srcIn),
    );
  }
}
