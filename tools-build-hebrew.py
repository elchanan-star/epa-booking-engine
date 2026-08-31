"""Build the plugin's Hebrew translation: languages/*.po and *.mo.

Why a real translation file and not more rows in TranslatePress:
TranslatePress works on rendered HTML. It never sees a REST error
returned as JSON, a wp_die() page, or the body of an email - and those
are exactly where a booking goes wrong and has to explain itself in the
guest's language. It also only ever helps this one site.

TranslatePress does switch WordPress's own locale to he_IL on a Hebrew
page (verified on the live site), so __() picks these up with no extra
wiring.

The .mo is written here rather than shelled out to msgfmt, which is not
installed on this machine. The format is small: a header, two tables of
offsets, and the strings themselves.
"""
import io
import os
import struct
import sys

sys.stdout.reconfigure(encoding="utf-8")

PLUGIN = r"C:\Users\ADMIN\Desktop\משימות\epa-booking-engine"
DOMAIN = "epa-booking-engine"

# ---------------------------------------------------------------------
# Front of house: what a guest can see.
# ---------------------------------------------------------------------
GUEST = {
    # class-assets.php - strings booking.js writes into the page
    "Add another date": "הוספת תאריך נוסף",
    "Edit": "עריכה",
    "Already in your booking": "כבר בהזמנה שלכם",
    "Booking for more than one date? Choose the first one now — you can add the rest at the end.":
        "מזמינים ליותר מתאריך אחד? בחרו את הראשון עכשיו — את השאר אפשר להוסיף בסוף.",
    "You can book up to 4 dates in one order. For more, please contact the restaurant.":
        "אפשר להזמין עד 4 תאריכים בהזמנה אחת. ליותר מזה, צרו קשר עם המסעדה.",
    "The branch applies to all the dates in this booking. Changing it here changes it for all of them.":
        "הסניף חל על כל התאריכים בהזמנה. שינוי כאן ישנה אותו לכולם.",
    "Loading available Shabbatot…": "טוען את השבתות הזמינות…",
    "Could not load Shabbat dates. Please refresh the page.":
        "לא הצלחנו לטעון את תאריכי השבתות. רעננו את העמוד ונסו שוב.",

    # class-rest.php - what a failed booking tells the guest
    "A valid email address is required.": "נדרשת כתובת אימייל תקינה.",
    "At least one diner is required for each selected meal.":
        "צריך לפחות סועד אחד בכל סעודה שנבחרה.",
    "At least one meal must be selected.": "צריך לבחור לפחות סעודה אחת.",
    "Could not save the booking. Please try again.": "לא הצלחנו לשמור את ההזמנה. נסו שוב.",
    "Missing required fields.": "חסרים שדות חובה.",
    "Please select a branch.": "בחרו סניף.",
    "Security check failed. Please refresh the page and try again.":
        "בדיקת האבטחה נכשלה. רעננו את העמוד ונסו שוב.",

    # class-checkout-controller.php - wp_die() pages
    "Booking not found.": "ההזמנה לא נמצאה.",
    "This booking could not be added to your cart. Please try booking again.":
        "לא הצלחנו להוסיף את ההזמנה לעגלה. נסו להזמין שוב.",
    "This booking link is invalid or has expired. Please start your booking again.":
        "הקישור להזמנה אינו תקין או שפג תוקפו. התחילו הזמנה חדשה.",

    # class-order-sections.php - order screens and emails
    "Shabbat meals subtotal": "סכום ביניים - סעודות שבת",
    "Takeaway subtotal": "סכום ביניים - טייקאווי",

    # class-holidays.php - festival names
    "Rosh Hashana": "ראש השנה",
    "Sukkot": "סוכות",
    "Shmini Atzeret": "שמיני עצרת",
    "Simchat Torah": "שמחת תורה",
    "Pesach": "פסח",
    "Shavuot": "שבועות",
}

# ---------------------------------------------------------------------
# Back of house: the admin screens.
# ---------------------------------------------------------------------
ADMIN = {
    # class-plugin.php
    "Bookings": "הזמנות",

    # Shared labels
    "Adults": "מבוגרים",
    "Children": "ילדים",
    "Branch": "סניף",
    "Shabbat": "שבת",
    "Total": "סה\u05f4כ",
    "Phone": "טלפון",
    "Email": "אימייל",
    "Meals": "סעודות",
    "Order": "הזמנת ווקומרס",
    "Reference": "אסמכתא",
    "Guests": "סועדים",
    "Payment": "תשלום",
    "Created": "נוצר",
    "Customer": "לקוח",
    "Currency": "מטבע",
    "Title": "כותרת",
    "Enabled": "פעיל",
    "Remove": "הסרה",
    "WooCommerce": "ווקומרס",
    "EPA Booking": "הזמנת EPA",
    "Reservation": "הזמנה",
    "Parasha": "פרשה",

    # class-booking-columns.php
    "Booking #": "הזמנה מס׳",
    "Booking Status": "סטטוס הזמנה",
    "WooCommerce Order": "הזמנת ווקומרס",
    "Copy Reference": "העתקת אסמכתא",
    "Copied!": "הועתק!",
    "Open Booking": "פתיחת ההזמנה",
    "Open WooCommerce Order": "פתיחת הזמנת הווקומרס",
    "Order missing": "ההזמנה חסרה",
    "Not checked out": "לא עבר לתשלום",
    "%1$d adults, %2$d children": "%1$d מבוגרים, %2$d ילדים",

    # class-booking-metaboxes.php
    "Booking ID": "מזהה הזמנה",
    "Booking Reference": "אסמכתת הזמנה",
    "Booking Timeline": "ציר הזמן של ההזמנה",
    "Creation Date": "תאריך יצירה",
    "Last Update": "עדכון אחרון",
    "First Name": "שם פרטי",
    "Last Name": "שם משפחה",
    "Guests per Meal": "סועדים לכל סעודה",
    "Total Guests": "סה\u05f4כ סועדים",
    "Total Price": "מחיר כולל",
    "Payment Status": "סטטוס תשלום",
    "Sync Status": "סנכרון סטטוס",
    "Open Checkout": "פתיחת התשלום",
    "Open Order": "פתיחת ההזמנה",
    "Booking Created": "ההזמנה נוצרה",
    "Order Created": "הזמנת הווקומרס נוצרה",
    "Checkout Started": "התשלום התחיל",
    "Payment Completed": "התשלום הושלם",
    "Cancelled": "בוטלה",
    "Refunded": "זוכתה",
    "Linked order not found": "ההזמנה המקושרת לא נמצאה",
    "— Not checked out yet": "— עוד לא עבר לתשלום",
    "WooCommerce is not active.": "ווקומרס אינו פעיל.",
    "You are not allowed to do that.": "אין לכם הרשאה לפעולה הזו.",
    "Booking status re-synced from WooCommerce.": "סטטוס ההזמנה סונכרן מחדש מווקומרס.",
    "%1$s: %2$d adults, %3$d children": "%1$s: %2$d מבוגרים, %3$d ילדים",
    "No WooCommerce order yet — this booking has not been through checkout.":
        "אין עדיין הזמנת ווקומרס — ההזמנה הזו לא עברה תשלום.",
    "Orphaned booking: a WooCommerce order was linked, but it no longer exists.":
        "הזמנה יתומה: הייתה מקושרת להזמנת ווקומרס, והיא כבר לא קיימת.",
    "This booking is orphaned: it references a WooCommerce order that no longer exists.":
        "ההזמנה הזו יתומה: היא מפנה להזמנת ווקומרס שכבר לא קיימת.",
    "WooCommerce is not active. This booking cannot be checked out until it is.":
        "ווקומרס אינו פעיל. אי אפשר להעביר את ההזמנה לתשלום עד שיופעל.",
    "Re-reads the current WooCommerce order status and re-applies it to this booking, in case they ever drift out of sync.":
        "קורא מחדש את סטטוס הזמנת הווקומרס ומחיל אותו על ההזמנה, למקרה שהשניים יצאו מסנכרון.",
    "Reconstructed from the current booking and order status — not a full historical audit log.":
        "משוחזר מהסטטוס הנוכחי של ההזמנה ושל הזמנת הווקומרס — לא יומן היסטורי מלא.",
    "Changing this only updates EPA Booking Engine's own record. It does not change the WooCommerce order.":
        "שינוי כאן מעדכן רק את הרשומה של התוסף. הוא לא משנה את הזמנת הווקומרס.",

    # class-booking-filters.php
    "All Booking Statuses": "כל סטטוסי ההזמנה",
    "All Payment Statuses": "כל סטטוסי התשלום",
    "All Shabbatot": "כל השבתות",

    # class-admin.php - settings screen
    "Settings sections": "מקטעי ההגדרות",
    "General Settings": "הגדרות כלליות",
    "Meals & Pricing": "סעודות ומחירים",
    "Shabbat Settings": "הגדרות שבת",
    "Festivals": "חגים",
    "Texts / Labels": "טקסטים ותוויות",
    "Save Settings": "שמירת ההגדרות",
    "Currency Symbol": "סמל המטבע",
    "Booking Form Title": "כותרת טופס ההזמנה",
    "Success Message": "הודעת הצלחה",
    "Error Message": "הודעת שגיאה",
    "Adult Price": "מחיר למבוגר",
    "Child Price": "מחיר לילד",
    "Festival Title": "כותרת לחג",
    "Festival Adult Price": "מחיר חג למבוגר",
    "Festival Child Price": "מחיר חג לילד",
    "Summary Image": "תמונה לסיכום",
    "Choose image": "בחירת תמונה",
    "Bookable Festivals": "חגים הניתנים להזמנה",
    "Number of Future Shabbatot": "מספר השבתות הקרובות",
    "Diaspora / Israel Mode": "מצב חו\u05f4ל / ישראל",
    "Diaspora (Hebcal i=off)": "חו\u05f4ל (Hebcal i=off)",
    "Israel (Hebcal i=on)": "ישראל (Hebcal i=on)",
    "WooCommerce Product ID": "מזהה מוצר בווקומרס",
    "Order notification per branch": "התראת הזמנה לכל סניף",
    "%s orders to": "הזמנות %s אל",
    "Step Titles": "כותרות השלבים",
    "Step 1 Title (Shabbat)": "כותרת שלב 1 (שבת)",
    "Step 2 Title (Branch)": "כותרת שלב 2 (סניף)",
    "Step 3 Title (Meals)": "כותרת שלב 3 (סעודות)",
    "Step 4 Title (Diners)": "כותרת שלב 4 (סועדים)",
    "Step 5 Title (Identification)": "כותרת שלב 5 (פרטים אישיים)",
    "Step 6 Title (Summary)": "כותרת שלב 6 (סיכום)",
    "Buttons": "כפתורים",
    "Continue Button Text": "טקסט כפתור ההמשך",
    "Back Button Text": "טקסט כפתור החזרה",
    "Submit Button Text": "טקסט כפתור השליחה",
    "Labels": "תוויות",
    "Adult Label": "תווית מבוגר",
    "Child Label": "תווית ילד",
    "Total Label": "תווית סה\u05f4כ",
    "Selected Label": "תווית \u05f4נבחר\u05f4",
    "Select Label": "תווית \u05f4בחירה\u05f4",
    "Identification & Summary": "פרטים אישיים וסיכום",
    "First Name Field Label": "תווית שדה שם פרטי",
    "Last Name Field Label": "תווית שדה שם משפחה",
    "Email Field Label": "תווית שדה אימייל",
    "Phone Field Label": "תווית שדה טלפון",
    "Summary: Shabbat Row Label": "סיכום: תווית שורת השבת",
    "Summary: Branch Row Label": "סיכום: תווית שורת הסניף",
    "Summary: Meals Row Label": "סיכום: תווית שורת הסעודות",
    "Payment Placeholder Text": "טקסט זמני לתשלום",
    "Validation Messages": "הודעות ולידציה",
    "Validation: Missing Shabbat": "ולידציה: לא נבחרה שבת",
    "Validation: Missing Branch": "ולידציה: לא נבחר סניף",
    "Validation: Missing Meal": "ולידציה: לא נבחרה סעודה",
    "Validation: Missing Guests": "ולידציה: לא הוזנו סועדים",
    "Validation: Missing First Name": "ולידציה: חסר שם פרטי",
    "Validation: Missing Last Name": "ולידציה: חסר שם משפחה",
    "Validation: Invalid Email": "ולידציה: אימייל לא תקין",
    "Validation: Missing Phone": "ולידציה: חסר טלפון",
    "Validation: Invalid Phone": "ולידציה: טלפון לא תקין",
    "Show this meal on the front-end": "הצגת הסעודה הזו באתר",
    "Shown instead of the title above when the booking is for a festival.":
        "מוצג במקום הכותרת שלמעלה כשההזמנה היא לחג.",
    "Leave empty to charge the same as Shabbat.":
        "השאירו ריק כדי לגבות את אותו מחיר כמו בשבת.",
    "Shown beside the summary when a guest selects this meal. Optional.":
        "מוצגת לצד הסיכום כשהלקוח בוחר את הסעודה. לא חובה.",
    "Ticked festivals are offered alongside the upcoming Shabbatot, including those that do not fall on a Saturday. Festival days only - the eves and intermediate days are not offered.":
        "חגים מסומנים מוצעים לצד השבתות הקרובות, כולל כאלה שאינם נופלים בשבת. ימי החג בלבד - ערבי החג וחול המועד לא מוצעים.",
    "Yom Kippur is not listed: its meals fall before and after the fast, which the evening/day pair booked here does not describe.":
        "יום כיפור אינו ברשימה: הסעודות שלו הן לפני הצום ואחריו, וזה לא מה שזוג הסעודות ערב/יום שמוזמן כאן מתאר.",
    "Where the New Order notification goes for each branch. Leave a branch empty to keep sending it to the default WooCommerce recipient (WooCommerce > Settings > Emails > New order). Only booking orders carry a branch; takeaway-only orders always use the WooCommerce recipient.":
        "לאן נשלחת התראת ההזמנה החדשה בכל סניף. השאירו סניף ריק כדי להמשיך לשלוח לנמען ברירת המחדל של ווקומרס (ווקומרס > הגדרות > אימיילים > הזמנה חדשה). רק הזמנות שולחן נושאות סניף; הזמנות טייקאווי בלבד נשלחות תמיד לנמען של ווקומרס.",
    "WooCommerce is not active. Bookings will be saved by EPA Booking Engine only, with no checkout step, until WooCommerce is installed and activated.":
        "ווקומרס אינו פעיל. ההזמנות יישמרו בתוסף בלבד, בלי שלב תשלום, עד שווקומרס יותקן ויופעל.",
    "WooCommerce is active. Bookings will be added to cart against: %1$s (ID %2$d).":
        "ווקומרס פעיל. ההזמנות יתווספו לעגלה מול: %1$s (מזהה %2$d).",
    "WooCommerce is active, but this product ID does not resolve to a real product. Bookings will still be saved, but checkout will not be offered until this is fixed.":
        "ווקומרס פעיל, אבל מזהה המוצר הזה לא מוביל למוצר אמיתי. ההזמנות יישמרו, אבל שלב התשלום לא יוצע עד שזה יתוקן.",

    # Meal defaults that also appear as __() in class-admin.php
    "Friday Night Dinner": "סעודת ליל שבת",
    "Shabbat Lunch": "סעודת שבת",
}

# ---------------------------------------------------------------------
# The defaults stored in the settings.
#
# These are database values, not code, so no extractor would ever find
# them - but the plugin passes them through translate() when it renders,
# so a site still running the shipped defaults gets Hebrew. A site whose
# admin has rewritten them gets their own text back untouched, which is
# the right answer.
# ---------------------------------------------------------------------
SETTINGS_DEFAULTS = {
    "Choose a Shabbat": "בחירת שבת",
    "Choose a Branch": "בחירת סניף",
    "Meal Selection": "בחירת סעודות",
    "Diners": "סועדים",
    "Identification Details": "פרטים אישיים",
    "Summary": "סיכום",
    "Next": "המשך",
    "Back": "חזרה",
    "Confirm Booking": "אישור ההזמנה",
    "Select": "בחירה",
    "✓ Selected": "✓ נבחר",
    "Payment integration is coming soon. Submit your details and our team will confirm payment with you directly.":
        "התשלום המקוון בדרך. שלחו את הפרטים ואנחנו נסגור אתכם את התשלום ישירות.",
    "Please select a Shabbat.": "בחרו שבת.",
    "Please select at least one meal.": "בחרו לפחות סעודה אחת.",
    "Please add at least one diner for each selected meal.":
        "הוסיפו לפחות סועד אחד לכל סעודה שנבחרה.",
    "First name is required.": "שם פרטי הוא שדה חובה.",
    "Last name is required.": "שם משפחה הוא שדה חובה.",
    "Please enter a valid email address.": "הזינו כתובת אימייל תקינה.",
    "Phone number is required.": "טלפון הוא שדה חובה.",
    "Please enter a valid phone number.": "הזינו מספר טלפון תקין.",
    # Meal titles, also settings values.
    "Festival Evening Meal": "סעודת ליל החג",
    "Festival Day Meal": "סעודת יום החג",
}

TRANSLATIONS = {}
TRANSLATIONS.update(GUEST)
TRANSLATIONS.update(ADMIN)
TRANSLATIONS.update(SETTINGS_DEFAULTS)


def write_mo(path, entries, header):
    """Minimal GNU .mo writer. msgfmt is not available on this machine."""
    items = [("", header)] + sorted(entries.items())

    # Each entry carries its own terminating NUL. Joining with a
    # separator instead leaves the final string unterminated, and then
    # every offset past the first block is one byte short - which reads
    # back as a truncated UTF-8 sequence rather than as a clear error.
    ids = b"".join(k.encode("utf-8") + b"\x00" for k, _ in items)
    strs = b"".join(v.encode("utf-8") + b"\x00" for _, v in items)

    keystart = 7 * 4 + 16 * len(items)
    valuestart = keystart + len(ids)

    koffsets, voffsets = [], []
    offset = 0
    for k, _ in items:
        b = k.encode("utf-8")
        koffsets.append((len(b), offset + keystart))
        offset += len(b) + 1
    offset = 0
    for _, v in items:
        b = v.encode("utf-8")
        voffsets.append((len(b), offset + valuestart))
        offset += len(b) + 1

    out = struct.pack(
        "<7I", 0x950412DE, 0, len(items), 7 * 4, 7 * 4 + len(items) * 8, 0, 0
    )
    for length, off in koffsets:
        out += struct.pack("<II", length, off)
    for length, off in voffsets:
        out += struct.pack("<II", length, off)
    out += ids + strs

    io.open(path, "wb").write(out)
    return len(items) - 1


def po_escape(text):
    return text.replace("\\", "\\\\").replace('"', '\\"').replace("\n", "\\n")


lang_dir = os.path.join(PLUGIN, "languages")
os.makedirs(lang_dir, exist_ok=True)

HEADER = (
    "Project-Id-Version: EPA Booking Engine\\n"
    "Language: he_IL\\n"
    "MIME-Version: 1.0\\n"
    "Content-Type: text/plain; charset=UTF-8\\n"
    "Content-Transfer-Encoding: 8bit\\n"
    "Plural-Forms: nplurals=2; plural=(n != 1);\\n"
).replace("\\n", "\n")

po = ['msgid ""', 'msgstr ""']
for line in HEADER.rstrip("\n").split("\n"):
    po.append('"%s\\n"' % line)
po.append("")
for src in sorted(TRANSLATIONS):
    po.append('msgid "%s"' % po_escape(src))
    po.append('msgstr "%s"' % po_escape(TRANSLATIONS[src]))
    po.append("")

po_path = os.path.join(lang_dir, "%s-he_IL.po" % DOMAIN)
mo_path = os.path.join(lang_dir, "%s-he_IL.mo" % DOMAIN)
io.open(po_path, "w", encoding="utf-8", newline="\n").write("\n".join(po))
count = write_mo(mo_path, TRANSLATIONS, HEADER)

print("תורגמו: %d מחרוזות" % count)
print("po: %s (%d bytes)" % (os.path.basename(po_path), os.path.getsize(po_path)))
print("mo: %s (%d bytes)" % (os.path.basename(mo_path), os.path.getsize(mo_path)))

# Read the .mo back with Python's own parser as a check.
import gettext

with io.open(mo_path, "rb") as fh:
    cat = gettext.GNUTranslations(fh)
probe = [
    "Add another date",
    "Security check failed. Please refresh the page and try again.",
    "Rosh Hashana",
    "%1$d adults, %2$d children",
]
print()
print("--- קריאה חוזרת מה-mo ---")
for p in probe:
    print("   %-55s -> %s" % (p[:55], cat.gettext(p)))
