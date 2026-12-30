type FileLike = { name: string; size: number; lastModified: number };

/** Identifies a chosen file list, so a shown preview can be tied to exactly the files it was made from. */
export function filesSignature(files: FileLike[]): string {
    return JSON.stringify(
        files.map((file) => [file.name, file.size, file.lastModified]),
    );
}
