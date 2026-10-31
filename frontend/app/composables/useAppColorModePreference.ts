/**
 * mode_switch: true = light, false = dark (đồng bộ với users.mode_switch).
 */
export function useAppColorModePreference() {
  const modeSwitchCookie = useCookie<boolean>('app-mode-switch', {
    default: () => true
  })

  const modeSwitch = useState<boolean>('app-mode-switch', () => {
    const raw = modeSwitchCookie.value
    if (typeof raw === 'boolean') return raw
    if (raw === 'false' || raw === 0 || raw === '0') return false
    return true
  })

  const colorMode = useColorMode()

  function applyModeSwitch(next: boolean, updatePreference = true) {
    modeSwitch.value = next
    modeSwitchCookie.value = next
    if (updatePreference) {
      colorMode.preference = next ? 'light' : 'dark'
    }
  }

  function syncFromColorMode() {
    applyModeSwitch(colorMode.value !== 'dark')
  }

  return {
    modeSwitch,
    modeSwitchCookie,
    applyModeSwitch,
    syncFromColorMode
  }
}
