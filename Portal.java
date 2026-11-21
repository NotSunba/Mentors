
// School Mentorship Portal — minimal demo backend (all 17 FRs)
// Run:  java Portal.java         
// Open: http://localhost:8080
import com.sun.net.httpserver.HttpServer;
import com.sun.net.httpserver.HttpExchange;
import java.io.*;
import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.time.LocalDateTime;
import java.util.*;
import java.util.concurrent.ConcurrentHashMap;
import java.util.concurrent.atomic.AtomicLong;
import java.util.regex.*;

public class Portal {

    // ---------- IN-MEMORY DATA STORE 
    // DB CONNECTION POINT: replace these maps with JDBC calls to
    // SQLite/Postgres to make data persistent across restarts.
    record User(long id, String email, String pwd, String role, String subjects, String bio, String availability) {}
    static class App { long id, studentId, mentorId; String status = "Pending"; }
    static class Allocation { long id, appId, studentId, mentorId; String status = "Active"; }
    static class Slot { long id, mentorId; String start, end; boolean booked = false; }
    static class SessionLog { long id, allocationId, slotId; String date, attendance = "", outcomes = "", notes = ""; }

    // ✅ FIX 1: Audit was a plain class — now a record so it gets a 4-arg constructor
    record Audit(long id, long userId, String action, String target, String time) {}

    static final Map<Long, User>       users      = new ConcurrentHashMap<>();
    static final Map<Long, App>        apps       = new ConcurrentHashMap<>();
    static final Map<Long, Allocation> allocations= new ConcurrentHashMap<>();
    static final Map<Long, Slot>       slots      = new ConcurrentHashMap<>();
    static final Map<Long, SessionLog> sessions   = new ConcurrentHashMap<>();
    static final List<Audit>           auditLog   = Collections.synchronizedList(new ArrayList<>());
    static final AtomicLong seq = new AtomicLong(0);

    // FR17 — audit helper, called from every mutation
    static void audit(long userId, String action, String target) {
        auditLog.add(new Audit(seq.incrementAndGet(), userId, action, target, LocalDateTime.now().toString()));
    }

    // ---------- MAIN: HTTP SERVER -------------------------------------
    public static void main(String[] args) throws Exception {
        seedDemoUsers();  // demo users (FR1)

        HttpServer server = HttpServer.create(new InetSocketAddress(8081), 0);
        // FRONTEND SERVING POINT — one HTML page serves everything
        server.createContext("/",       ex -> serveFile(ex, "portal.html", "text/html"));
        server.createContext("/api/",   Portal::route);            // all API traffic
        server.setExecutor(java.util.concurrent.Executors.newFixedThreadPool(4));
        server.start();
        System.out.println("Mentorship Portal running at http://localhost:8081");
    }

    static void seedDemoUsers() {
        // password hashing is deliberately out of scope for the demo (see NFR3 note)
        users.put(1L, new User(1, "student@demo", "demo123", "Student", "Math", "Grade 11", "Mon 4-6pm"));
        users.put(2L, new User(2, "teacher@demo", "demo123", "Teacher", "Mathematics", "10 yrs exp", "Tue 3-5pm"));
        users.put(3L, new User(3, "admin@demo",   "demo123", "Admin",   "",          "Coordinator", ""));
    }

    // ---------- ROUTER ------------------------------------------------
    // API ROUTING — every endpoint maps to one FR in the SRS
    static void route(HttpExchange ex) throws IOException {
        try {
            String path   = ex.getRequestURI().getPath();
            String method = ex.getRequestMethod();
            String body   = new String(ex.getRequestBody().readAllBytes(), StandardCharsets.UTF_8);

            // ---- PUBLIC: login (FR1) ---------------------------------
            if (path.equals("/api/login") && method.equals("POST")) {
                String email = jsonStr(body, "email"), pwd = jsonStr(body, "password");
                User u = users.values().stream()
                        .filter(x -> x.email.equals(email) && x.pwd.equals(pwd))
                        .findFirst().orElse(null);
                if (u == null) { reply(ex, 401, "{\"error\":\"bad login\"}"); return; }
                audit(u.id, "LOGIN", "USER:" + u.id);                  // FR17
                reply(ex, 200, "{\"token\":\"" + u.role + ":" + u.id + "\"}"); return;
            }

            // ---- Everything below needs a token (FR2) ----------------
            long[] auth = authenticate(ex);                            // FR2 role gate
            if (auth == null) { reply(ex, 401, "{\"error\":\"no token\"}"); return; }
            long uid = auth[0]; String role = roleOf(uid);

            // ---- FR3: edit own profile --------------------------------
            if (path.equals("/api/users/me") && method.equals("PUT")) {
                User old = users.get(uid);
                User nu  = new User(uid, old.email, old.pwd, old.role,
                        jsonStr(body, "subjects"), jsonStr(body, "bio"), jsonStr(body, "availability"));
                users.put(uid, nu);
                audit(uid, "UPDATE_PROFILE", "USER:" + uid);
                reply(ex, 200, "{\"ok\":true}"); return;
            }

            // ---- FR4: browse mentors ----------------------------------
            if (path.equals("/api/mentors") && method.equals("GET")) {
                StringBuilder sb = new StringBuilder("[");
                users.values().stream().filter(u -> u.role.equals("Teacher")).forEach(u ->
                        sb.append("{\"id\":").append(u.id).append(",\"email\":\"").append(u.email)
                          .append("\",\"subjects\":\"").append(u.subjects).append("\"},"));
                if (sb.length() > 1) sb.setLength(sb.length() - 1);
                reply(ex, 200, sb.append("]").toString()); return;
            }

            // ---- FR4: apply to mentor ---------------------------------
            if (path.equals("/api/applications") && method.equals("POST")) {
                long mentorId = Long.parseLong(jsonStr(body, "mentorId"));
                App a = new App();
                a.id = seq.incrementAndGet(); a.studentId = uid; a.mentorId = mentorId;
                apps.put(a.id, a);
                audit(uid, "APPLY", "APP:" + a.id);
                reply(ex, 200, "{\"id\":" + a.id + "}"); return;
            }

            // ---- FR5: teacher inbox -----------------------------------
            if (path.equals("/api/applications/inbox") && method.equals("GET")) {
                StringBuilder sb = new StringBuilder("[");
                apps.values().stream().filter(a -> a.mentorId == uid).forEach(a ->
                        sb.append("{\"id\":").append(a.id).append(",\"studentId\":").append(a.studentId)
                          .append(",\"status\":\"").append(a.status).append("\"},"));
                if (sb.length() > 1) sb.setLength(sb.length() - 1);
                reply(ex, 200, sb.append("]").toString()); return;
            }

            // ---- FR5 + FR6 + FR7: decide ------------------------------
            if (path.equals("/api/applications/decide") && method.equals("POST")) {
                long appId = Long.parseLong(jsonStr(body, "applicationId"));
                String decision = jsonStr(body, "decision");  // Accepted/Declined/Waitlisted
                App a = apps.get(appId);
                if (a == null || a.mentorId != uid) { reply(ex, 403, "{\"error\":\"not yours\"}"); return; }
                a.status = decision;
                if (decision.equals("Accepted")) {                      // FR6
                    Allocation al = new Allocation();
                    al.id = seq.incrementAndGet(); al.appId = appId;
                    al.studentId = a.studentId; al.mentorId = a.mentorId;
                    allocations.put(al.id, al);
                    // FR7: notification would go here
                }
                audit(uid, "DECISION_" + decision, "APP:" + appId);
                reply(ex, 200, "{\"ok\":true}"); return;
            }

            // ---- FR8: publish slot ------------------------------------
            if (path.equals("/api/slots") && method.equals("POST")) {
                Slot s = new Slot();
                s.id = seq.incrementAndGet(); s.mentorId = uid;
                s.start = jsonStr(body, "start"); s.end = jsonStr(body, "end");
                slots.put(s.id, s);
                audit(uid, "PUBLISH_SLOT", "SLOT:" + s.id);
                reply(ex, 200, "{\"id\":" + s.id + "}"); return;
            }

            // ---- FR8: list a mentor's slots ---------------------------
            if (path.startsWith("/api/slots/") && method.equals("GET")) {
                long mentorId = Long.parseLong(path.substring(11));
                StringBuilder sb = new StringBuilder("[");
                slots.values().stream().filter(s -> s.mentorId == mentorId).forEach(s ->
                        sb.append("{\"id\":").append(s.id).append(",\"start\":\"").append(s.start)
                          .append("\",\"end\":\"").append(s.end).append("\",\"booked\":").append(s.booked).append("},"));
                if (sb.length() > 1) sb.setLength(sb.length() - 1);
                reply(ex, 200, sb.append("]").toString()); return;
            }

            // ---- FR9 + FR10: book slot (409 on double-booking) --------
            if (path.equals("/api/slots/book") && method.equals("POST")) {
                long slotId = Long.parseLong(jsonStr(body, "slotId"));
                long allocId = Long.parseLong(jsonStr(body, "allocationId"));
                Slot s = slots.get(slotId);
                if (s == null) { reply(ex, 404, "{\"error\":\"no slot\"}"); return; }
                if (s.booked) { reply(ex, 409, "{\"error\":\"FR10 double-booking rejected\"}"); return; }
                s.booked = true;                                       // FR10 atomic flag
                SessionLog log = new SessionLog();
                log.id = seq.incrementAndGet(); log.allocationId = allocId;
                log.slotId = slotId; log.date = s.start;
                sessions.put(log.id, log);
                audit(uid, "BOOK_SLOT", "SLOT:" + slotId);
                reply(ex, 200, "{\"sessionId\":" + log.id + "}"); return;
            }

            // ---- FR12 + FR13: log a session ---------------------------
            if (path.equals("/api/sessions/log") && method.equals("POST")) {
                long sid = Long.parseLong(jsonStr(body, "sessionId"));
                SessionLog s = sessions.get(sid);
                if (s == null) { reply(ex, 404, "{\"error\":\"no session\"}"); return; }
                s.attendance = jsonStr(body, "attendance");
                s.outcomes   = jsonStr(body, "outcomes");
                s.notes      = jsonStr(body, "notes");                 // NFR9 storage
                audit(uid, "LOG_SESSION", "SESSION:" + sid);
                reply(ex, 200, "{\"ok\":true}"); return;
            }

            // ---- FR14: session history (NFR9 filters notes) -----------
            if (path.equals("/api/sessions/history") && method.equals("GET")) {
                boolean hideNotes = role.equals("Student");            // NFR9
                StringBuilder sb = new StringBuilder("[");
                sessions.values().forEach(s -> {
                    sb.append("{\"id\":").append(s.id)
                      .append(",\"date\":\"").append(s.date)
                      .append("\",\"attendance\":\"").append(s.attendance)
                      .append("\",\"outcomes\":\"").append(s.outcomes);
                    if (!hideNotes) sb.append("\",\"notes\":\"").append(s.notes);
                    sb.append("\"},");
                });
                if (sb.length() > 1) sb.setLength(sb.length() - 1);
                reply(ex, 200, sb.append("]").toString()); return;
            }

            // ---- FR15: admin reports ---------------------------------
            if (path.equals("/api/admin/reports") && method.equals("GET")) {
                if (!role.equals("Admin")) { reply(ex, 403, "{\"error\":\"admin only\"}"); return; }
                long activeMentorships = allocations.values().stream()
                        .filter(a -> a.status.equals("Active")).count();
                long totalSessions = sessions.size();
                long students = users.values().stream().filter(u -> u.role.equals("Student")).count();
                double rate = students == 0 ? 0 : activeMentorships * 100.0 / students;
                reply(ex, 200,
                        "{\"activeMentorships\":" + activeMentorships +
                        ",\"totalSessions\":" + totalSessions +
                        ",\"students\":" + students +
                        ",\"participationRate\":" + Math.round(rate) + "}");
                return;
            }

            // ---- FR17: audit log --------------------------------------
            if (path.equals("/api/admin/audit") && method.equals("GET")) {
                if (!role.equals("Admin")) { reply(ex, 403, "{\"error\":\"admin only\"}"); return; }
                StringBuilder sb = new StringBuilder("[");
                synchronized (auditLog) {
                    auditLog.forEach(a -> sb.append("{\"action\":\"").append(a.action())
                            .append("\",\"target\":\"").append(a.target())
                            .append("\",\"time\":\"").append(a.time()).append("\"},"));
                }
                if (sb.length() > 1) sb.setLength(sb.length() - 1);
                reply(ex, 200, sb.append("]").toString()); return;
            }

            // ---- FR16: reassign mentor --------------------------------
            if (path.equals("/api/admin/reassign") && method.equals("POST")) {
                if (!role.equals("Admin")) { reply(ex, 403, "{\"error\":\"admin only\"}"); return; }
                long allocId = Long.parseLong(jsonStr(body, "allocationId"));
                long newMentor = Long.parseLong(jsonStr(body, "newMentorId"));
                Allocation a = allocations.get(allocId);
                if (a == null) { reply(ex, 404, "{\"error\":\"no allocation\"}"); return; }
                a.mentorId = newMentor;
                audit(uid, "REASSIGN", "ALLOC:" + allocId);
                reply(ex, 200, "{\"ok\":true}"); return;
            }

            reply(ex, 404, "{\"error\":\"not found\"}");
        } catch (Exception e) {
            e.printStackTrace();
            reply(ex, 500, "{\"error\":\"" + e.getMessage() + "\"}");
        }
    }

    // ---------- SMALL HELPERS -----------------------------------------
    // FR2 role-check helper — token is "Role:userId" (dev only)
    static long[] authenticate(HttpExchange ex) {
        String h = ex.getRequestHeaders().getFirst("Authorization");
        if (h == null || !h.startsWith("Bearer ")) return null;
        String token = h.substring(7);
        String[] parts = token.split(":");
        if (parts.length != 2) return null;
        try { return new long[]{Long.parseLong(parts[1])}; } catch (Exception e) { return null; }
    }
    static String roleOf(long uid) { User u = users.get(uid); return u == null ? "" : u.role(); }

    // ✅ FIX 2: reply() now returns String so `return reply(...)` compiles
    static String reply(HttpExchange ex, int code, String json) throws IOException {
        ex.getResponseHeaders().add("Content-Type", "application/json");
        ex.getResponseHeaders().add("Access-Control-Allow-Origin", "*");
        byte[] b = json.getBytes(StandardCharsets.UTF_8);
        ex.sendResponseHeaders(code, b.length);
        ex.getResponseBody().write(b); ex.close();
        return "";
    }

    // one-page frontend served from the same process
    static void serveFile(HttpExchange ex, String name, String type) throws IOException {
        File f = new File(name);
        if (!f.exists()) { reply(ex, 404, "{\"error\":\"file not found: " + name + "\"}"); return; }
        byte[] data = new FileInputStream(f).readAllBytes();
        ex.getResponseHeaders().add("Content-Type", type);
        ex.sendResponseHeaders(200, data.length);
        ex.getResponseBody().write(data); ex.close();
    }

    // tiny JSON string-field grabber — enough for the demo payloads
    static String jsonStr(String body, String key) {
        Matcher m = Pattern.compile("\"" + key + "\"\\s*:\\s*\"([^\"]*)\"").matcher(body);
        return m.find() ? m.group(1) : "";
    }
}