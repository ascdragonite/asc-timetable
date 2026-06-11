<?php

/**
 * Checks for scheduling conflicts before saving an assignment.
 *
 * @param int      $section_id   Section being assigned
 * @param int      $lecturer_id  Lecturer being assigned
 * @param int      $room_id      Room being assigned
 * @param string   $day_of_week  Day of the timeslot
 * @param string   $start_time   Start time (HH:MM:SS)
 * @param string   $end_time     End time (HH:MM:SS)
 *
 * @return array   List of conflict messages, empty if none
 */
function checkConflicts(
    int    $section_id,
    int    $lecturer_id,
    int    $room_id,
    string $day_of_week,
    string $start_time,
    string $end_time
): array {
    $conflicts = [];

    // ── 1. ROOM CONFLICT ─────────────────────────────────────
    // Same room, same day, overlapping time, different section
    $stmt = db()->prepare("
        SELECT s.section_id, s.section_name, c.course_name
        FROM sections s
        JOIN timeslots t  ON t.timeslot_id = s.timeslot_id
        JOIN courses c    ON c.course_id   = s.course_id
        WHERE s.room_id      = ?
        AND   s.section_id  != ?
        AND   t.day_of_week  = ?
        AND   t.start_time   < ?
        AND   t.end_time     > ?
    ");
    $stmt->execute([$room_id, $section_id, $day_of_week, $end_time, $start_time]);
    $room_conflicts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($room_conflicts as $rc) {
        $conflicts[] = "Room conflict: this room is already booked for "
            . htmlspecialchars($rc['course_name'] . ' — ' . $rc['section_name'])
            . " on $day_of_week at that time.";
    }

    // ── 2. LECTURER CONFLICT ─────────────────────────────────
    // Same lecturer, same day, overlapping time, different section
    $stmt = db()->prepare("
        SELECT s.section_id, s.section_name, c.course_name
        FROM sections s
        JOIN timeslots t  ON t.timeslot_id = s.timeslot_id
        JOIN courses c    ON c.course_id   = s.course_id
        WHERE s.lecturer_id  = ?
        AND   s.section_id  != ?
        AND   t.day_of_week  = ?
        AND   t.start_time   < ?
        AND   t.end_time     > ?
    ");
    $stmt->execute([$lecturer_id, $section_id, $day_of_week, $end_time, $start_time]);
    $lecturer_conflicts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($lecturer_conflicts as $lc) {
        $conflicts[] = "Lecturer conflict: this lecturer is already teaching "
            . htmlspecialchars($lc['course_name'] . ' — ' . $lc['section_name'])
            . " on $day_of_week at that time.";
    }

    // ── 3. CAPACITY CONFLICT ─────────────────────────────────
    // Room capacity less than section class size
    $stmt = db()->prepare("
        SELECT r.capacity, s.class_size
        FROM rooms r, sections s
        WHERE r.room_id    = ?
        AND   s.section_id = ?
    ");
    $stmt->execute([$room_id, $section_id]);
    $cap = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($cap && $cap['capacity'] < $cap['class_size']) {
        $conflicts[] = "Capacity conflict: room capacity ({$cap['capacity']}) "
            . "is less than section class size ({$cap['class_size']}).";
    }

    return $conflicts;
}
