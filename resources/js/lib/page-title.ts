/** Browser tab title: "<page> - <app>", or just the app name (the home page is titled with it). */
export function pageTitle(title: string, appName: string): string {
    return title && title !== appName ? `${title} - ${appName}` : appName;
}
