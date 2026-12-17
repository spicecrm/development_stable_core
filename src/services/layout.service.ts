/**
 * @module services
 */
import {Injectable, EventEmitter, signal} from '@angular/core';

/**
 * a helper service that supprts managing the layout dimensions. This is added where the mediaqueries are not suffieit because e.g. components are rendered differently depending on teh sreensize
 */
@Injectable({
    providedIn: 'root'
})
export class layout {
    /**
     * holds the height of the header. The header can change with the layout changes and since the component is fixed other components need to adopt accordingly
     */
    public headerheight = 90;

    /**
     * true while a page shows its own header instead of the global header of logged in users, e.g. the public documentation
     */
    public isGlobalHeaderHidden = signal<boolean>(false);

    /**
     * true on a touch device without a mouse, such as a phone or tablet, resolved once since the kind of device does not change while the app runs
     */
    public readonly isHandheld: boolean = window.matchMedia('(pointer: coarse) and (hover: none)').matches;

    /**
     * true while a file input can open a camera of the device directly: the browser supports capture, which a desktop browser does not, and a camera was found or the browser offers no way to look for one
     */
    public hasCamera = signal<boolean>('capture' in HTMLInputElement.prototype);

    constructor() {
        this.detectCamera();
    }

    /**
     * looks for a video input among the media devices of the browser and sets hasCamera from it, without asking for camera permission
     */
    private detectCamera(): void {
        if (!this.hasCamera() || !navigator.mediaDevices?.enumerateDevices) return;

        navigator.mediaDevices.enumerateDevices()
            .then(devices => this.hasCamera.set(devices.some(device => device.kind == 'videoinput')))
            .catch(() => undefined);
    }

    /**
     * returns the size of the screen in the proper size category
     *
     * >1024 => large
     * 768 - 1023 => medium
     * <768 => small
     */
    get screenwidth(): 'large' | 'medium' | 'small' {
        let width = window.innerWidth;
        if (width >= 1024) return 'large';
        if (width >= 768) return 'medium';
        return 'small';
    }

    /**
     * holds the screen size options
     */
    public screenSizeOptions = [
        {
            title: 'LBL_DESKTOP',
            icon: 'desktop',
            value: '100%',
        },
        {
            title: 'LBL_TABLET',
            icon: 'tablet_portrait',
            value: '768px',
        },
        {
            title: 'LBL_MOBILE',
            icon: 'phone_portrait',
            value: '320px',
        }
    ];
}
