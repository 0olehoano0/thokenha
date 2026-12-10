import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

const sessionKey = 'thokenha.session';

export async function readSession() {
  return Platform.OS === 'web' ? sessionStorage.getItem(sessionKey) : SecureStore.getItemAsync(sessionKey);
}

export async function writeSession(value: string) {
  if (Platform.OS === 'web') {
    sessionStorage.setItem(sessionKey, value);
  } else {
    await SecureStore.setItemAsync(sessionKey, value);
  }
}

export async function deleteSession() {
  if (Platform.OS === 'web') {
    sessionStorage.removeItem(sessionKey);
  } else {
    await SecureStore.deleteItemAsync(sessionKey);
  }
}
