<?php

namespace App\Schedule;

enum ScheduleFormat: string
{
    /** frab schedule.xml, also exported by pretalx and Pentabarf (e.g. FOSDEM). */
    case Xml = 'xml';
    /** c3voc schedule.json, also exported by frab and pretalx. */
    case Json = 'json';

    /** iCalendar with one event per talk, e.g. from Indico. */
    case Ics = 'ics';
}
