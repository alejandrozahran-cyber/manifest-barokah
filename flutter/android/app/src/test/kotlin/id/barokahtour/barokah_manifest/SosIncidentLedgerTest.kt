package id.barokahtour.barokah_manifest

import org.junit.Assert.*
import org.junit.Test

class SosIncidentLedgerTest {
    @Test fun twoIncidentsResolveSeparately() {
        val state = SosIncidentLedger(); state.enable()
        assertTrue(state.push(1, 1, true)); assertTrue(state.push(2, 1, true))
        assertEquals(setOf(1, 2), state.activeIds)
        assertTrue(state.push(1, 2, false)); assertEquals(setOf(2), state.activeIds)
        assertTrue(state.push(2, 2, false)); assertTrue(state.activeIds.isEmpty())
    }
    @Test fun duplicateAndOutOfOrderDoNotReviveOrMute() {
        val state = SosIncidentLedger(); state.enable()
        assertTrue(state.push(1, 2, false)); assertFalse(state.push(1, 1, true))
        assertTrue(state.push(1, 3, true)); assertFalse(state.push(1, 2, false))
        val rev = state.revision
        assertFalse(state.push(1, 3, true)); assertEquals(rev, state.revision)
        assertFalse(state.push(1, null, false)); assertEquals(setOf(1), state.activeIds)
        assertFalse(state.push(0, 4, false))
    }
    @Test fun snapshotMustNotMuteConcurrentPush() {
        val state = SosIncidentLedger(); state.enable(); val before = state.revision
        state.push(2, 1, true); assertFalse(state.snapshot(before, emptyMap()))
        assertTrue(state.snapshot(state.revision, mapOf(2 to 1L, 3 to 1L)))
        assertTrue(state.snapshot(state.revision, mapOf(3 to 1L)))
        assertEquals(setOf(3), state.activeIds)
    }
    @Test fun legacyMessagesAndSignedOutState() {
        val state = SosIncidentLedger(); assertFalse(state.push(1, 1, true)); state.enable()
        state.push(1, null, true); state.push(1, null, false)
        assertFalse(state.push(1, null, true)); assertTrue(state.activeIds.isEmpty())
        assertTrue(state.snapshot(state.revision, mapOf(1 to null)))
        assertEquals(setOf(1), state.activeIds)
        val stale = state.revision; state.disable(); state.enable()
        assertFalse(state.snapshot(stale, mapOf(1 to 1L))); assertTrue(state.activeIds.isEmpty())
    }
}
