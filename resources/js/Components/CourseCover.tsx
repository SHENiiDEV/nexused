import React, { useState } from 'react';
import { Course } from '../types';
import { CourseTrackId, getCourseTrack } from '../constants/courseTracks';

interface CourseCoverProps {
    course?: Partial<Course> | null;
    title?: string;
    topic?: string;
    category?: string;
    slug?: string;
    thumbnailUrl?: string | null;
    level?: string;
    aspectRatio?: 'video' | 'wide' | 'square';
    badge?: string;
    className?: string;
}

/**
 * Deterministic pseudo-random numbers, so a course keeps the same cover on every page.
 */
function createSeededRandom(seed: string): () => number {
    let state = 7;
    for (const char of seed) {
        state = (state * 31 + char.charCodeAt(0)) >>> 0;
    }

    return () => {
        state = (state * 1664525 + 1013904223) >>> 0;

        return state / 4294967296;
    };
}

function getLanguageGlyph(title: string, topic: string): string {
    const level = title.match(/\b[ABC][12]\b/)?.[0];
    if (level) {
        return level;
    }

    const text = `${topic} ${title}`;
    if (/german/i.test(text)) {
        return 'De';
    }

    return /spanish/i.test(text) ? 'Es' : 'En';
}

/**
 * Line artwork for a 320x180 canvas, one motif per track, varied by the course seed.
 */
function CoverArtwork({ trackId, title, topic }: { trackId: CourseTrackId; title: string; topic: string }) {
    const random = createSeededRandom(title);
    const between = (min: number, max: number) => min + random() * (max - min);

    switch (trackId) {
        case 'languages': {
            const originY = between(60, 120);

            return (
                <>
                    {[28, 56, 84, 112, 140, 168].map((radius) => (
                        <circle key={radius} cx="236" cy={originY} r={radius} opacity={1 - radius / 210} />
                    ))}
                    <circle cx="236" cy={originY} r="10" fill="currentColor" stroke="none" />
                    <text
                        x="24"
                        y="138"
                        fontSize="84"
                        fontWeight="700"
                        letterSpacing="-4"
                        fill="currentColor"
                        stroke="none"
                    >
                        {getLanguageGlyph(title, topic)}
                    </text>
                </>
            );
        }

        case 'design': {
            const startY = between(110, 150);
            const endY = between(30, 70);
            const handleX = between(110, 160);

            return (
                <>
                    {Array.from({ length: 8 }, (_, column) => (
                        <path key={column} d={`M${20 + column * 40} 0V180`} opacity="0.18" />
                    ))}
                    {Array.from({ length: 4 }, (_, row) => (
                        <path key={row} d={`M0 ${30 + row * 40}H320`} opacity="0.18" />
                    ))}
                    <path d={`M60 ${startY}C${handleX} ${startY - 110} ${320 - handleX} ${endY + 110} 260 ${endY}`} strokeWidth="5" />
                    <path d={`M60 ${startY}L${handleX} ${startY - 110}M260 ${endY}L${320 - handleX} ${endY + 110}`} opacity="0.6" />
                    <circle cx={handleX} cy={startY - 110} r="5" fill="currentColor" stroke="none" />
                    <circle cx={320 - handleX} cy={endY + 110} r="5" fill="currentColor" stroke="none" />
                    <rect x="53" y={startY - 7} width="14" height="14" fill="white" strokeWidth="3" />
                    <rect x="253" y={endY - 7} width="14" height="14" fill="white" strokeWidth="3" />
                </>
            );
        }

        case 'management': {
            return (
                <>
                    {[0, 1, 2, 3].map((column) => {
                        const cards = 1 + Math.floor(between(0, 3.99));

                        return (
                            <g key={column}>
                                <path d={`M${28 + column * 68} 28h56`} strokeWidth="4" />
                                {Array.from({ length: cards }, (_, card) => (
                                    <rect
                                        key={card}
                                        x={28 + column * 68}
                                        y={42 + card * 30}
                                        width="56"
                                        height="22"
                                        rx="4"
                                        fill="currentColor"
                                        fillOpacity={random() > 0.6 ? 0.85 : 0.14}
                                        strokeOpacity="0.5"
                                    />
                                ))}
                            </g>
                        );
                    })}
                </>
            );
        }

        case 'business': {
            const heights = Array.from({ length: 8 }, (_, bar) => 24 + bar * 11 + between(-14, 18));

            return (
                <>
                    {heights.map((height, bar) => (
                        <rect
                            key={bar}
                            x={28 + bar * 34}
                            y={156 - height}
                            width="22"
                            height={height}
                            rx="3"
                            fill="currentColor"
                            fillOpacity={bar === heights.length - 1 ? 0.9 : 0.2}
                            stroke="none"
                        />
                    ))}
                    <polyline
                        points={heights.map((height, bar) => `${39 + bar * 34},${142 - height}`).join(' ')}
                        strokeWidth="3.5"
                    />
                    <path d="M20 157H300" opacity="0.5" />
                </>
            );
        }

        case 'cloud': {
            const highlighted = Math.floor(between(0, 4));

            return (
                <>
                    {[3, 2, 1, 0].map((layer) => {
                        const y = 46 + layer * 28;

                        return (
                            <path
                                key={layer}
                                d={`M160 ${y - 28}L268 ${y}L160 ${y + 28}L52 ${y}Z`}
                                fill={layer === highlighted ? 'currentColor' : 'white'}
                                fillOpacity={layer === highlighted ? 0.9 : 0.55}
                                strokeWidth="2.5"
                            />
                        );
                    })}
                </>
            );
        }

        case 'ai': {
            const layers = [3, 5, 4, 2].map((count, layer) =>
                Array.from({ length: count }, (_, node) => ({
                    x: 50 + layer * 73,
                    y: 90 + (node - (count - 1) / 2) * 32,
                })),
            );

            return (
                <>
                    {layers.slice(0, -1).flatMap((nodes, layer) =>
                        nodes.flatMap((from) =>
                            layers[layer + 1].map((to) => (
                                <path
                                    key={`${from.x}-${from.y}-${to.y}`}
                                    d={`M${from.x} ${from.y}L${to.x} ${to.y}`}
                                    opacity={random() > 0.7 ? 0.85 : 0.2}
                                />
                            )),
                        ),
                    )}
                    {layers.flat().map((node) => (
                        <circle
                            key={`${node.x}-${node.y}`}
                            cx={node.x}
                            cy={node.y}
                            r="8"
                            fill={random() > 0.5 ? 'currentColor' : 'white'}
                            strokeWidth="2.5"
                        />
                    ))}
                </>
            );
        }

        default: {
            const hub = { x: between(130, 190), y: between(75, 105) };
            const nodes = Array.from({ length: 7 }, (_, node) => {
                const angle = (node / 7) * Math.PI * 2 + between(-0.25, 0.25);

                return { x: hub.x + Math.cos(angle) * between(80, 120), y: hub.y + Math.sin(angle) * between(48, 66) };
            });

            return (
                <>
                    {nodes.map((node, index) => {
                        const next = nodes[(index + 1) % nodes.length];

                        return (
                            <g key={index}>
                                <path d={`M${hub.x} ${hub.y}L${node.x} ${node.y}`} />
                                <path d={`M${node.x} ${node.y}L${next.x} ${next.y}`} strokeDasharray="3 6" opacity="0.6" />
                            </g>
                        );
                    })}
                    {nodes.map((node, index) => (
                        <circle key={index} cx={node.x} cy={node.y} r="9" fill="white" strokeWidth="2.5" />
                    ))}
                    <circle cx={hub.x} cy={hub.y} r="18" fill="currentColor" stroke="none" />
                </>
            );
        }
    }
}

export function CourseCover({
    course,
    title,
    topic,
    category,
    thumbnailUrl,
    aspectRatio = 'video',
    badge,
    className = '',
}: CourseCoverProps) {
    const [imgError, setImgError] = useState(false);

    const aspectClass = {
        video: 'aspect-video',
        wide: 'aspect-[21/9]',
        square: 'aspect-square',
    }[aspectRatio];

    const courseTitle = course?.title || title || 'Course';
    const courseTopic = course?.topic || topic || category || '';
    const track = getCourseTrack(courseTopic, courseTitle);

    // Auto-generated /thumbnails/*.svg files repeat the title and most are malformed XML, so only uploaded images are used.
    const thumbnail = course?.thumbnail_url || thumbnailUrl || null;
    const uploadedImage = thumbnail && !thumbnail.startsWith('/thumbnails/') ? thumbnail : null;

    return (
        <div className={`relative overflow-hidden select-none ${aspectClass} ${track.tint} ${className}`}>
            {uploadedImage && !imgError ? (
                <img
                    src={uploadedImage}
                    alt=""
                    onError={() => setImgError(true)}
                    className="h-full w-full object-cover object-center"
                    loading="lazy"
                />
            ) : (
                <svg
                    viewBox="0 0 320 180"
                    preserveAspectRatio="xMidYMid slice"
                    aria-hidden="true"
                    className="h-full w-full"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                >
                    <CoverArtwork trackId={track.id} title={courseTitle} topic={courseTopic} />
                </svg>
            )}

            {badge && (
                <span className="absolute top-3 right-3 rounded-md bg-white px-2 py-1 text-[11px] leading-none font-semibold text-slate-900 shadow-xs">
                    {badge}
                </span>
            )}
        </div>
    );
}
