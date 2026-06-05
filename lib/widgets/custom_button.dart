import 'package:flutter/material.dart';
import '../config/theme.dart';
import '../config/constants.dart';

class CustomButton extends StatefulWidget {
  final String label;
  final VoidCallback? onPressed;
  final bool isLoading;
  final bool isEnabled;
  final ButtonType type;
  final double? width;
  final double? height;
  final IconData? icon;
  final Color? backgroundColor;
  final Color? textColor;

  const CustomButton({
    Key? key,
    required this.label,
    required this.onPressed,
    this.isLoading = false,
    this.isEnabled = true,
    this.type = ButtonType.primary,
    this.width,
    this.height,
    this.icon,
    this.backgroundColor,
    this.textColor,
  }) : super(key: key);

  @override
  State<CustomButton> createState() => _CustomButtonState();
}

class _CustomButtonState extends State<CustomButton>
    with SingleTickerProviderStateMixin {
  late AnimationController _controller;
  late Animation<double> _scale;

  @override
  void initState() {
    super.initState();

    _controller = AnimationController(
      duration: const Duration(milliseconds: 120),
      vsync: this,
    );

    _scale = Tween<double>(begin: 1.0, end: 0.96).animate(
      CurvedAnimation(parent: _controller, curve: Curves.easeOut),
    );
  }

  void _down(TapDownDetails d) {
    if (widget.isEnabled && !widget.isLoading) {
      _controller.forward();
    }
  }

  void _up(TapUpDetails d) {
    _controller.reverse();
  }

  void _cancel() {
    _controller.reverse();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bool active = widget.isEnabled && !widget.isLoading;

    return GestureDetector(
      onTapDown: _down,
      onTapUp: _up,
      onTapCancel: _cancel,
      onTap: active ? widget.onPressed : null,
      child: AnimatedBuilder(
        animation: _scale,
        builder: (context, child) {
          return Transform.scale(
            scale: _scale.value,
            child: child,
          );
        },
        child: SizedBox(
          width: widget.width,
          height: widget.height ?? AppDimensions.buttonHeightMedium,
          child: _buildButton(active),
        ),
      ),
    );
  }

  Widget _buildButton(bool active) {
    switch (widget.type) {
      case ButtonType.primary:
        return _buildPrimary(active);
      case ButtonType.secondary:
        return _buildSecondary(active);
      case ButtonType.outline:
        return _buildOutline(active);
      case ButtonType.text:
        return _buildText(active);
    }
  }

  Widget _buildPrimary(bool active) {
    return ElevatedButton(
      onPressed: widget.onPressed,
      style: ElevatedButton.styleFrom(
        backgroundColor: widget.backgroundColor ?? AppColors.primaryDark,
        disabledBackgroundColor: AppColors.lightGray,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        ),
      ),
      child: _content(active),
    );
  }

  Widget _buildSecondary(bool active) {
    return ElevatedButton(
      onPressed: widget.onPressed,
      style: ElevatedButton.styleFrom(
        backgroundColor: AppColors.secondary,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        ),
      ),
      child: _content(active),
    );
  }

  Widget _buildOutline(bool active) {
    return OutlinedButton(
      onPressed: widget.onPressed,
      style: OutlinedButton.styleFrom(
        side: BorderSide(
          color: widget.backgroundColor ?? AppColors.primaryDark,
        ),
      ),
      child: _content(active,
          color: widget.backgroundColor ?? AppColors.primaryDark),
    );
  }

  Widget _buildText(bool active) {
    return TextButton(
      onPressed: widget.onPressed,
      child: _content(active,
          color: widget.backgroundColor ?? AppColors.primaryDark),
    );
  }

  Widget _content(bool active, {Color? color}) {
    final c = color ?? AppColors.white;

    if (widget.isLoading) {
      return SizedBox(
        width: 18,
        height: 18,
        child: CircularProgressIndicator(
          strokeWidth: 2,
          valueColor: AlwaysStoppedAnimation(c),
        ),
      );
    }

    if (widget.icon != null) {
      return Row(
        mainAxisAlignment: MainAxisAlignment.center,
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(widget.icon, color: c),
          const SizedBox(width: 8),
          Text(widget.label,
              style: TextStyle(color: c, fontWeight: FontWeight.bold)),
        ],
      );
    }

    return Text(
      widget.label,
      style: TextStyle(color: c, fontWeight: FontWeight.bold),
    );
  }
}

enum ButtonType { primary, secondary, outline, text }