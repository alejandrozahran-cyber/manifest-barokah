package id.barokahtour.barokah_manifest

/** Logical SOS state, independent of Android notification APIs.
 * The server increments event_version on every SOS status transition.
 * A resolve is a tombstone so a delayed older push cannot revive it. */
internal class SosIncidentLedger(
    var enabled: Boolean = false,
    var revision: Long = 0L,
    val states: MutableMap<Int, Event> = mutableMapOf()
) {
    data class Event(val version: Long?, val active: Boolean)
    val activeIds: Set<Int> get() = states.filterValues { it.active }.keys.toSet()

    fun enable(): Boolean {
        if (enabled) return false
        enabled = true
        revision++
        return true
    }

    fun disable() {
        enabled = false
        states.clear()
        revision++
    }

    /** Apply a single push, never replace unrelated incidents. */
    fun push(id: Int, version: Long?, active: Boolean): Boolean {
        if (!enabled || id <= 0 || (version != null && version <= 0)) return false
        val old = states[id]
        if (old != null) {
            // Legacy pushes cannot override ordered state; only a server
            // snapshot can reconcile an ambiguous reactivation.
            if (old.version != null && (version == null || version <= old.version)) return false
            if (old.version == null && version == null && (!old.active || active == old.active)) return false
        }
        states[id] = Event(version, active)
        revision++
        return true
    }

    /** GET began at token. A concurrent push/logout invalidates that
     * snapshot; leave last known native alarms intact and poll again. */
    fun snapshot(token: Long, active: Map<Int, Long?>): Boolean {
        if (!enabled || token != revision || active.any { it.key <= 0 || (it.value != null && it.value!! <= 0) }) return false
        // An active row cannot be older than an already-delivered ordered event.
        if (active.any { (id, version) ->
                val prior = states[id]
                prior?.version != null && (version == null || version < prior.version ||
                    (version == prior.version && !prior.active))
            }) return false
        val next = states.toMutableMap()
        for ((id, event) in states) if (event.active && id !in active) next[id] = event.copy(active = false)
        for ((id, version) in active) next[id] = Event(version, true)
        if (next != states) {
            states.clear(); states.putAll(next); revision++
        }
        return true
    }
}
