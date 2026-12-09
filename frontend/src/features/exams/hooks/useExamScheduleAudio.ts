import { useCallback, useEffect, useState, useSyncExternalStore } from 'react'
import {
  alarmAudioSnapshot,
  installAlarmAudio,
  playAlarm,
  stopAlarm,
  subscribeAlarmAudio,
  unlockAlarmAudio,
} from '../utils/alarmAudio'

/** Alertas breves del horario. El aviso visual funciona aunque el navegador bloquee el audio. */
export function useExamScheduleAudio() {
  const [owner] = useState(() => Symbol('alarma'))
  const snapshot = useSyncExternalStore(subscribeAlarmAudio, alarmAudioSnapshot)

  useEffect(() => {
    const uninstall = installAlarmAudio()
    return () => {
      stopAlarm(owner)
      uninstall()
    }
  }, [owner])

  const play = useCallback(() => playAlarm(owner), [owner])
  const stop = useCallback(() => stopAlarm(owner), [owner])
  /** Para el botón «Probar sonido»: activa el audio dentro del mismo toque y suena. */
  const test = useCallback(async () => {
    await unlockAlarmAudio()
    return playAlarm(owner)
  }, [owner])

  return {
    playing: snapshot.owner === owner,
    ready: snapshot.status === 'ready',
    status: snapshot.status,
    play,
    stop,
    test,
  }
}
