"""Đối chiếu đặc tả trợ lý với Laravel và tệp HTML, không gọi API hoặc ghi dữ liệu."""
from collections import Counter
from pathlib import Path
import json
import re
import subprocess

HERE = Path(__file__).resolve().parent
BACKEND = HERE.parents[1] / "backend"


def ensure(condition, message):
    if not condition:
        raise ValueError(message)


def check_schema(schema, name):
    if schema["type"] == "object":
        ensure(schema.get("additionalProperties") is False, f"{name} cho phép trường ngoài đặc tả")
        fields = schema["properties"]
        ensure(set(schema["required"]) <= fields.keys(), f"{name} thiếu khai báo trường bắt buộc")
        for field, spec in fields.items():
            check_schema(spec, f"{name}.{field}")
    elif schema["type"] == "array":
        ensure(schema["maxItems"] >= schema["minItems"], f"{name} sai giới hạn mảng")
        check_schema(schema["items"], f"{name}[]")
    else:
        ensure(schema["type"] in ("integer", "number", "string", "boolean"), f"{name} sai kiểu")


def main():
    source = json.loads((HERE / "admin-tools.json").read_text(encoding="utf-8"))
    html = (HERE / "Tra-cuu-va-dien-phieu-AI.html").read_text(encoding="utf-8")
    bundled = json.JSONDecoder().raw_decode(html.split("const manifest = ", 1)[1])[0]
    ensure(source == bundled, "Danh mục trong HTML không còn khớp admin-tools.json")
    listing = subprocess.check_output(
        ["php", "artisan", "route:list", "--name=crm.", "--json"], cwd=BACKEND, text=True
    )
    routes = {row["name"]: row for row in json.loads(listing)}
    seen = set()
    counts = Counter()
    for tool in source["tools"]:
        name, mode = tool["name"], tool["mode"]
        ensure(re.fullmatch(r"[a-z][a-z0-9_]{0,63}", name) and name not in seen, f"Sai hoặc trùng tên {name}")
        seen.add(name)
        ensure(mode in ("read", "confirm", "prepare", "open"), f"{name} sai chế độ")
        ensure(tool["requiresConfirmation"] == (mode == "confirm"), f"{name} sai cơ chế xác nhận")
        ensure(tool["route"] in routes, f"{name} không tìm thấy tuyến")
        route = routes[tool["route"]]
        if mode == "open":
            ensure(not tool["demo"] and "GET" in routes[tool["view"]]["method"], f"{name} không có trang xem")
        else:
            ensure(("GET" in route["method"]) == (mode != "confirm"), f"{name} sai phương thức")
        access = tool["access"]
        feature = access["feature"]
        required = feature + (",act" if access["level"] == "act" else "")
        guards = [m.split(":")[-1] for m in route["middleware"] if "EnsureCrmAccess:" in m]
        if guards:
            ensure(required in guards, f"{name} khai báo {required}, tuyến yêu cầu {guards}")
            if mode in ("confirm", "prepare"):
                ensure(access["level"] == "act", f"{name} thiếu quyền thao tác")
        elif name == "announcement_history":
            # Hộp thư và lịch sử gửi dùng chung URL. Controller chỉ mở thẻ đã gửi khi có quyền.
            controller = BACKEND / "app/Http/Controllers/Crm/System/NotificationController.php"
            ensure(tool["route"] == "crm.notifications.index" and required == "notifications"
                   and "CrmAccess::canView($user, 'notifications')" in controller.read_text(encoding="utf-8"),
                   "Cần kiểm tra lại quyền xem thông báo đã gửi")
        else:
            ensure(feature in ("self", "sections"), f"{name} cần đối chiếu quyền trong controller")
        if feature in ("reports_hub", "payables") or name.startswith("expense_"):
            ensure(access["cost"], f"{name} thiếu quyền giá vốn")
        if tool.get("viewerDemo"):
            ensure(mode == "read" and not access["cost"], f"{name} sai quyền nhân viên chỉ xem")
        check_schema(tool["inputSchema"], name)
        counts[(mode, tool["demo"])] += 1
    print(f"Đã kiểm tra {len(seen)} công cụ.")
    for (mode, demo), count in sorted(counts.items()):
        print(mode, "dùng thử" if demo else "đặc tả", count)


if __name__ == "__main__":
    main()
