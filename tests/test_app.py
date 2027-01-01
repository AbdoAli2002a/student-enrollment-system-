"""Automated HTTP tests for the Student Enrollment System (Python standard library only).

Usage: import a fresh database.sql, start the app, then run
    python3 tests/test_app.py http://localhost:8000
"""
import csv as csvmod, os, http.cookiejar, io, re, sys, urllib.error, urllib.parse, urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
passed = failed = 0

def check(name, cond):
    global passed, failed
    if cond:
        passed += 1
        print('PASS', name)
    else:
        failed += 1
        print('FAIL', name)

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar),
                                             urllib.request.HTTPRedirectHandler())
    def req(self, path, data=None):
        r = urllib.request.Request(BASE + path, data=data)
        try:
            with self.op.open(r) as resp:
                return resp.status, resp.read().decode('utf-8', 'replace'), resp.geturl()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode('utf-8', 'replace'), e.geturl()
    def get(self, path):
        return self.req(path)
    def token(self, path):
        s, html, _ = self.get(path)
        m = re.search(r'name="csrf" value="([0-9a-f]+)"', html)
        return m.group(1) if m else ''
    def post(self, path, fields, form_page=None):
        items = list(fields.items()) if isinstance(fields, dict) else list(fields)
        items.append(('csrf', self.token(form_page or path)))
        return self.req(path, urllib.parse.urlencode(items, doseq=True).encode())

def card(html, label):
    m = re.search(re.escape(label) + r'</span><strong>([^<]+)</strong>', html)
    return m.group(1) if m else None

def student_id(c, student_no):
    s, html, _ = c.get('/students.php?q=' + urllib.parse.quote(student_no))
    m = re.search(r'<td>' + re.escape(student_no) + r'</td>.*?student_form\.php\?id=(\d+)', html, re.S)
    return m.group(1) if m else None

def enrollment_id(c, student_no):
    s, html, _ = c.get('/students.php?q=' + urllib.parse.quote(student_no))
    m = re.search(r'<td>' + re.escape(student_no) + r'</td>.*?enrollment\.php\?id=(\d+)', html, re.S)
    return m.group(1) if m else None

def offering_ids_for_codes(html, section, codes):
    """Return offering ids for the given subject codes in one section, from the enroll form."""
    ids = {}
    for row in re.findall(r'<tr class="">(.*?)</tr>', html, re.S):
        mcode = re.search(r'<td><b>([^<]+)</b></td>', row)
        msec = re.search(r'</td>\s*<td>([^<]+)</td>\s*<td>[A-Z]', row)
        # columns: checkbox, code, title, units, section, schedule, room, seats
        cells = re.findall(r'<td[^>]*>(.*?)</td>', row, re.S)
        mid = re.search(r'name="offering\[\]" value="(\d+)"', row)
        if not (mcode and mid and len(cells) >= 5):
            continue
        sec = re.sub(r'<[^>]+>', '', cells[4]).strip()
        if sec == section and mcode.group(1) in codes:
            ids[mcode.group(1)] = mid.group(1)
    return ids

# --- Access control ---------------------------------------------------------
anon = Client()
pages = ['/index.php', '/students.php', '/enrollments.php', '/offerings.php', '/subjects.php',
         '/settings.php', '/student_form.php', '/enroll.php?student_id=1', '/enrollment.php?id=1',
         '/cor.php?id=1', '/class_list.php?id=1']
check('all pages redirect to login when logged out', all(anon.get(p)[2].endswith('/login.php') for p in pages))
s, html, url = anon.post('/login.php', {'username': 'admin', 'password': 'wrong'})
check('wrong password is rejected', 'Invalid username or password' in html)
s, html, url = anon.req('/login.php', urllib.parse.urlencode({'username': 'admin', 'password': os.environ.get('TEST_ADMIN_PASSWORD', '')}).encode())
check('login form without CSRF token returns 400', s == 400)

admin = Client()
s, html, url = admin.post('/login.php', {'username': 'admin', 'password': os.environ.get('TEST_ADMIN_PASSWORD', '')})
check('admin can log in', url.endswith('/index.php') and 'Dashboard' in html)

reg = Client()
s, html, url = reg.post('/login.php', {'username': 'registrar', 'password': os.environ.get('TEST_REGISTRAR_PASSWORD', '')})
check('registrar can log in', url.endswith('/index.php') and 'Dashboard' in html)
s, html, url = reg.get('/settings.php')
check('registrar is forbidden from Settings', s == 403 and 'Only the administrator' in html)
s, html, url = admin.get('/settings.php')
check('admin can open Settings', s == 200 and 'Terms and Fees' in html)

# --- Dashboard with sample data ---------------------------------------------
s, html, _ = admin.get('/index.php')
check('dashboard: 16 total students', card(html, 'Total students') == '16')
check('dashboard: 11 enrolled this term', card(html, 'Enrolled this term') == '11')
check('dashboard: 0 enrolled today on a fresh import', card(html, 'Enrolled today') == '0')
check('dashboard: 27 class offerings', card(html, 'Class offerings') == '27')
check('dashboard: 65 of 1066 seats taken', card(html, 'Seats taken') == '65 / 1066')
check('dashboard: current term badge', '2nd Semester, A.Y. 2026-2027' in html)
check('dashboard: IT 203 is almost full (5/6)', re.search(r'IT 203.*BSIT 2-A.*5/6', html, re.S) is not None)
check('dashboard: recent enrollments include Villanueva', 'Villanueva, Rafael' in html and '2025-00011' in html)

# --- Students search and validation -----------------------------------------
s, html, _ = admin.get('/students.php?q=2026-00016')
check('search finds unenrolled student Soriano', 'Soriano, Lovely' in html and 'Not enrolled' in html)
sid_mendoza = student_id(admin, '2026-00005')
sid_soriano = student_id(admin, '2026-00016')
sid_juan = student_id(admin, '2026-00001')
check('looked up student ids', bool(sid_mendoza and sid_soriano and sid_juan))

s, html, _ = admin.post('/student_form.php', {
    'last_name': '', 'first_name': 'Test', 'middle_name': '', 'gender': 'Male',
    'birthdate': '2007-01-01', 'program_id': '1', 'year_level': '1',
    'email': '', 'contact_no': '', 'address': '',
})
check('add student requires a last name', 'Last name and first name are required.' in html)
s, html, _ = admin.post('/student_form.php', {
    'last_name': 'Demo', 'first_name': 'Student', 'middle_name': '', 'gender': 'Male',
    'birthdate': '2020-01-01', 'program_id': '1', 'year_level': '1',
    'email': 'bad', 'contact_no': '123', 'address': '',
})
check('add student rejects too-young birthdate', '15 to 80 years old' in html)
check('add student rejects invalid email', 'valid email address' in html)
check('add student rejects invalid contact number', '09171234567' in html)

s, html, url = admin.post('/student_form.php', {
    'last_name': 'Lopez', 'first_name': 'Andrea', 'middle_name': 'Cruz', 'gender': 'Female',
    'birthdate': '2007-05-20', 'program_id': '1', 'year_level': '1',
    'email': 'andrea.lopez@example.com', 'contact_no': '09179876543', 'address': 'Concepcion, Tarlac',
})
check('new student is added and numbered 2026-00017', 'Student added with student number 2026-00017' in html or '2026-00017' in html)
sid_lopez = student_id(admin, '2026-00017')
check('new student appears in the list', sid_lopez is not None)

s, html, url = admin.post('/student_form.php?id=' + sid_lopez, {
    'last_name': 'Lopez', 'first_name': 'Andrea', 'middle_name': 'Cruz', 'gender': 'Female',
    'birthdate': '2007-05-20', 'program_id': '1', 'year_level': '1',
    'email': 'andrea.lopez@example.com', 'contact_no': '09179876543', 'address': 'Capas, Tarlac',
}, form_page='/student_form.php?id=' + (sid_lopez or '0'))
check('student record can be updated', 'Student record updated.' in html)

# --- Enroll a student with the BSIT 1-A block -------------------------------
s, html, url = admin.get('/enroll.php?student_id=' + sid_juan)
check('already-enrolled student is redirected to their study load', 'enrollment.php?id=' in url and 'already enrolled this term' in html)

s, html, _ = admin.get('/enroll.php?student_id=' + sid_mendoza)
ids_a = offering_ids_for_codes(html, 'BSIT 1-A', ['IT 102', 'IT 103', 'IT 104', 'GE 104', 'GE 105', 'PE 102', 'NSTP 2'])
check('enroll form lists the 7 recommended BSIT 1-A subjects', len(ids_a) == 7)

# Too few units
s, html, _ = admin.post('/enroll.php?student_id=' + sid_mendoza,
                        [('offering[]', ids_a['PE 102'])],
                        form_page='/enroll.php?student_id=' + sid_mendoza)
check('enrollment below 3 units is rejected', 'Select at least 3 units.' in html)

# Same subject twice (need all offerings visible)
s, html, _ = admin.get('/enroll.php?student_id=' + sid_mendoza + '&all=1')
id_102a = offering_ids_for_codes(html, 'BSIT 1-A', ['IT 102']).get('IT 102')
id_102b = offering_ids_for_codes(html, 'BSIT 1-B', ['IT 102']).get('IT 102')
id_cs   = offering_ids_for_codes(html, 'BSCS 1-A', ['CS 102']).get('CS 102')
check('all-offerings view includes IT 102 A, IT 102 B and CS 102', bool(id_102a and id_102b and id_cs))
s, html, _ = admin.post('/enroll.php?student_id=' + sid_mendoza + '&all=1',
                        [('offering[]', id_102a), ('offering[]', id_102b)],
                        form_page='/enroll.php?student_id=' + sid_mendoza + '&all=1')
check('selecting two sections of IT 102 is rejected', 'IT 102 is selected twice' in html)
s, html, _ = admin.post('/enroll.php?student_id=' + sid_mendoza + '&all=1',
                        [('offering[]', id_102a), ('offering[]', id_cs)],
                        form_page='/enroll.php?student_id=' + sid_mendoza + '&all=1')
check('IT 102 and CS 102 at the same MW 8:00 slot conflict', 'Schedule conflict' in html and 'IT 102' in html and 'CS 102' in html)

# Successful enrollment
s, html, url = admin.post('/enroll.php?student_id=' + sid_mendoza,
                          [('offering[]', ids_a[c]) for c in ['IT 102', 'IT 103', 'IT 104', 'GE 104', 'GE 105', 'PE 102', 'NSTP 2']],
                          form_page='/enroll.php?student_id=' + sid_mendoza)
check('Mendoza is enrolled in the BSIT 1-A block', 'Enrollment saved' in html and 'enrollment.php?id=' in url)
eid_mendoza = enrollment_id(admin, '2026-00005')
s, html, _ = admin.get('/enrollment.php?id=' + (eid_mendoza or '0'))
check('study load shows 20 total units', 'Total units' in html and re.search(r'Total units</td><td class="num">20</td>', html) is not None)
check('assessment tuition is P10,400.00', '10,400.00' in html)
check('assessment lab fee is P2,400.00', '2,400.00' in html)
check('assessment miscellaneous fee is P3,800.00', '3,800.00' in html)
check('assessment total is P16,600.00', '16,600.00' in html)

s, html, _ = admin.get('/cor.php?id=' + (eid_mendoza or '0'))
check('COR shows student number, 20 units and total assessment',
      'CERTIFICATE OF REGISTRATION' in html and '2026-00005' in html and 'MENDOZA, John Paul' in html
      and re.search(r'Total units</td><td class="num">20</td>', html) is not None
      and '16,600.00' in html)

s, html, _ = admin.get('/index.php')
check('dashboard enrolled this term is now 12', card(html, 'Enrolled this term') == '12')
check('dashboard enrolled today is now 1', card(html, 'Enrolled today') == '1')

# --- Add, drop and cancel ---------------------------------------------------
# Add PE 102 of another section should conflict or be same subject; add nothing already in load.
# GE 104 BSIT 1-B is same subject. Use a free GE? All GE 104 is same subject.
# Soriano is still free. For Mendoza, try adding a conflicting class from the dropdown.
s, html, _ = admin.get('/enrollment.php?id=' + (eid_mendoza or '0'))
# Drop PE 102 (2 units): remaining 18, still above min 3
m = re.search(r'Drop PE 102.*name="offering_id" value="(\d+)"', html, re.S)
pe_off = m.group(1) if m else None
check('found PE 102 offering on the study load', pe_off is not None)
s, html, url = admin.post('/enrollment.php?id=' + eid_mendoza,
                          {'action': 'drop', 'offering_id': pe_off},
                          form_page='/enrollment.php?id=' + eid_mendoza)
check('PE 102 can be dropped', 'Subject dropped' in html)
s, html, _ = admin.get('/enrollment.php?id=' + eid_mendoza)
check('load is 18 units after dropping PE 102', re.search(r'Total units</td><td class="num">18</td>', html) is not None)
s, html, url = admin.post('/enrollment.php?id=' + eid_mendoza,
                          {'action': 'add', 'offering_id': pe_off},
                          form_page='/enrollment.php?id=' + eid_mendoza)
check('PE 102 can be added back', 'Subject added' in html)

s, html, url = admin.post('/enrollment.php?id=' + eid_mendoza,
                          {'action': 'cancel'},
                          form_page='/enrollment.php?id=' + eid_mendoza)
check('enrollment can be cancelled', 'Enrollment cancelled' in html)
s, html, _ = admin.get('/students.php?q=2026-00005')
check('cancelled student can be enrolled again', 'Enroll' in html and 'View Load' not in html)

# Re-enroll after cancel
s, html, url = admin.post('/enroll.php?student_id=' + sid_mendoza,
                          [('offering[]', ids_a['IT 102']), ('offering[]', ids_a['IT 103']), ('offering[]', ids_a['GE 104'])],
                          form_page='/enroll.php?student_id=' + sid_mendoza)
check('student can be enrolled again after a cancellation', 'Enrollment saved' in html)

# --- Full class -------------------------------------------------------------
# Add a 1-seat section of a subject, fill it with Lopez, then Soriano should be blocked.
s, html, _ = admin.get('/subjects.php')
# Use existing subject GE 105 (id we'll get from the add-class form)
s, html, _ = admin.get('/offerings.php')
m = re.search(r'<option value="(\d+)">GE 105 -', html)
ge105_id = m.group(1) if m else ''
s, html, url = admin.post('/offerings.php', {
    'id': '0', 'subject_id': ge105_id, 'section': 'BSIT 1-C', 'days': 'F',
    'time_start': '16:00', 'time_end': '19:00', 'room': 'RM 199',
    'instructor': 'Test Instructor', 'capacity': '1',
})
check('1-seat GE 105 BSIT 1-C class is added', 'Class added to the schedule.' in html)
s, html, _ = admin.get('/offerings.php?q=BSIT+1-C')
m = re.search(r'GE 105.*BSIT 1-C.*class_list\.php\?id=(\d+)', html, re.S)
tiny_id = m.group(1) if m else None
# also try edit link
if not tiny_id:
    m = re.search(r'BSIT 1-C.*?offerings\.php\?edit=(\d+)', html, re.S)
    tiny_id = m.group(1) if m else None
check('looked up the 1-seat offering id', tiny_id is not None)

s, html, _ = admin.get('/enroll.php?student_id=' + sid_lopez + '&all=1')
# GE 105 1-C plus enough units: GE 104 1-B and PE? Need 3+ units. GE 105 is 3 units. That's enough.
s, html, url = admin.post('/enroll.php?student_id=' + sid_lopez + '&all=1',
                          [('offering[]', tiny_id)],
                          form_page='/enroll.php?student_id=' + sid_lopez + '&all=1')
check('Lopez takes the only seat in GE 105 1-C', 'Enrollment saved' in html)

s, html, _ = admin.get('/enroll.php?student_id=' + sid_soriano + '&all=1')
check('full class is shown as Full and not selectable', re.search(r'value="' + re.escape(tiny_id or '') + r'"[^>]*disabled', html) is not None or 'Full' in html)
s, html, _ = admin.post('/enroll.php?student_id=' + sid_soriano + '&all=1',
                        [('offering[]', tiny_id)],
                        form_page='/enroll.php?student_id=' + sid_soriano + '&all=1')
check('enrolling in a full class is rejected', 'is full' in html or 'Select at least' in html)

# --- Class list and CSV -----------------------------------------------------
s, html, _ = admin.get('/class_list.php?id=24')  # IT 203, 5 students
check('IT 203 class list has 5 students', 'IT 203' in html and '5 of 6' in html and 'Villanueva, Rafael' in html)
s, html, url = admin.get('/class_list.php?id=24&export=1')
check('class list CSV downloads', '2025-00011' in html and 'Villanueva' in html)
s, html, _ = admin.get('/enrollments.php')
check('enrollments list includes the current term', '2nd Semester, A.Y. 2026-2027' in html and '2026-00001' in html)
s, body, _ = admin.get('/enrollments.php?export=1')
check('enrollments CSV has a header and Juan Dela Cruz', 'Student No' in body.splitlines()[0] and '2026-00001' in body and 'Dela Cruz' in body)

# --- Settings (admin) and offerings validation ------------------------------
s, html, _ = admin.post('/offerings.php', {
    'id': '0', 'subject_id': ge105_id, 'section': 'BAD', 'days': 'XX',
    'time_start': '10:00', 'time_end': '09:00', 'room': '', 'instructor': '', 'capacity': '0',
})
check('invalid days are rejected', 'Days must use M, T, W, Th, F, S' in html)
check('end time must be later than start time', 'End time must be later than start time' in html)
check('room is required', 'Room is required' in html)

s, html, url = admin.post('/settings.php', {
    'action': 'add', 'school_year': '2027-2028', 'semester': '1st Semester',
    'tuition_per_unit': '550', 'misc_fee': '4000', 'lab_fee': '1300',
})
check('admin can add a future term', 'Term 1st Semester, A.Y. 2027-2028 added.' in html)

s, html, _ = admin.get('/offerings.php?q=IT+203')
check('class schedule search finds IT 203', 'Networking 1' in html and 'NET LAB' in html)

s, html, _ = admin.get('/subjects.php')
check('subjects page lists IT 102 and GE 104', 'IT 102' in html and 'Mathematics in the Modern World' in html)

print('\n%s passed, %s failed' % (passed, failed))
sys.exit(1 if failed else 0)
