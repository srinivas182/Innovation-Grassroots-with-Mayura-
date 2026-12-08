/**
 * S16 Data saver: no images and no video until tapped. It follows the person's choice (shared with
 * the website's low-data setting); when they have not chosen, it is on for metered connections
 * (mobile data) and off on Wi-Fi.
 */

export interface ConnectionInfo {
    type: 'wifi' | 'cellular' | 'none' | 'unknown' | string;
    isExpensive?: boolean | null;
}

export type DataSaverChoice = 'on' | 'off' | 'auto';

export function dataSaverOn(choice: DataSaverChoice, connection: ConnectionInfo): boolean {
    if (choice === 'on') return true;
    if (choice === 'off') return false;
    if (connection.isExpensive === true) return true;
    return connection.type === 'cellular';
}

/** Whether to load a picture or video now, or show a "Tap to load" placeholder. */
export function loadMedia(choice: DataSaverChoice, connection: ConnectionInfo, tapped: boolean): boolean {
    if (connection.type === 'none') return false;
    return tapped || !dataSaverOn(choice, connection);
}

/** The website's low-data flag maps to "on"; otherwise the app decides by connection. */
export function choiceFromServer(lowDataMode: boolean | undefined, local: DataSaverChoice | null): DataSaverChoice {
    if (local !== null) return local;
    return lowDataMode ? 'on' : 'auto';
}
