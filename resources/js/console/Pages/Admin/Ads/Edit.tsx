import AdForm, { type AdValues } from './Form';

export default function AdEdit({ ad }: { ad: AdValues }) {
    return <AdForm mode="edit" ad={ad} />;
}