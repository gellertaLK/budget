export function showsBackToTop(
    scrollY: number,
    viewportHeight: number,
): boolean {
    return scrollY > viewportHeight;
}
